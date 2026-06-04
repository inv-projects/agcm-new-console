<?php
@ini_set('display_errors', '1');
@ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once 'db_config.php';

/* ---------------------- helpers ---------------------- */
function q($con, $sql) {
    $res = $con->query($sql);
    if ($res === false) throw new Exception($con->error);
    return $res;
}

function tables($con) {
    $out = [];
    $res = q($con, "SHOW TABLES");
    while ($row = $res->fetch_array(MYSQLI_NUM)) $out[] = $row[0];
    return $out;
}

function columns($con, $table) {
    $cols = [];
    $res = $con->query("SHOW COLUMNS FROM `$table`"); // don't throw here – table may not exist
    if ($res) {
        while ($r = $res->fetch_assoc()) $cols[$r['Field']] = $r;
    }
    return $cols;
}

function tableExists($con, $table) {
    $res = $con->query("SHOW TABLES LIKE '".$con->real_escape_string($table)."'");
    return ($res && $res->num_rows > 0);
}

function countSafe($con, $table) {
    if (!tableExists($con, $table)) return 0;
    $res = $con->query("SELECT COUNT(*) AS c FROM `$table`");
    if ($res) { $row = $res->fetch_assoc(); return (int)$row['c']; }
    return 0;
}

function primaryKey($con, $table) {
    if (!tableExists($con, $table)) return null;
    $res = $con->query("SHOW KEYS FROM `$table` WHERE Key_name='PRIMARY'");
    if ($res && $row = $res->fetch_assoc()) return $row['Column_name'];
    return null;
}

function createSQL($con, $table) {
    $res = q($con, "SHOW CREATE TABLE `$table`");
    $row = $res->fetch_assoc();
    return $row['Create Table'] ?? null;
}

/* ---------------------- AJAX actions ---------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: text/plain; charset=utf-8');

    $action = $_POST['action'];
    $table  = isset($_POST['table']) ? trim($_POST['table']) : '';
    if ($table === '') { echo "❌ Table not provided."; exit; }

    try {
        if ($action === 'create_table') {
            if (tableExists($destCon, $table)) { echo "⚠️ Table '$table' already exists in destination."; exit; }
            $sql = createSQL($sourceCon, $table);
            if (!$sql) { echo "❌ Could not fetch CREATE statement for '$table' from source."; exit; }
            if ($destCon->query($sql)) echo "✅ Created table '$table' in destination.";
            else echo "❌ Error creating table '$table': ".$destCon->error;
            exit;
        }

        if ($action === 'add_columns') {
            if (!tableExists($destCon, $table)) { echo "❌ Destination table '$table' is missing. Create the table first."; exit; }

            $src = columns($sourceCon, $table);
            $dst = columns($destCon, $table);
            $added = 0; $errors = [];

            foreach ($src as $name => $def) {
                if (!isset($dst[$name])) {
                    $col = "`{$name}` {$def['Type']}";
                    if ($def['Null'] === 'NO') $col .= " NOT NULL";
                    if (!is_null($def['Default'])) $col .= " DEFAULT '".$destCon->real_escape_string($def['Default'])."'";
                    if (!empty($def['Extra']))  $col .= " ".$def['Extra'];
                    $sql = "ALTER TABLE `$table` ADD COLUMN $col";
                    if ($destCon->query($sql)) $added++;
                    else $errors[] = $destCon->error;
                }
            }
            if ($added > 0) echo "✅ Added $added missing column(s) to '$table'.".(!empty($errors) ? " ⚠️ Errors: ".implode(" | ", $errors) : "");
            else echo "ℹ️ No missing columns to add for '$table'.";
            exit;
        }

        if ($action === 'transfer_data') {
            $truncate = isset($_POST['truncate']) ? (int)$_POST['truncate'] : 0;
            if (!tableExists($sourceCon, $table)) { echo "❌ Source table '$table' not found."; exit; }
            if (!tableExists($destCon,   $table)) { echo "❌ Destination table '$table' not found. Create it first."; exit; }

            // Find common columns
            $srcCols = array_keys(columns($sourceCon, $table));
            $dstCols = array_keys(columns($destCon, $table));
            $common  = array_values(array_intersect($srcCols, $dstCols));
            if (empty($common)) { echo "❌ No common columns between source and destination for '$table'."; exit; }

            if ($truncate) {
                if (!$destCon->query("TRUNCATE TABLE `$table`")) { echo "❌ TRUNCATE failed for '$table': ".$destCon->error; exit; }
            }

            $pk = primaryKey($destCon, $table); // may be null

            $colList = "`".implode("`,`", $common)."`";
            $insCount = 0; $errCount = 0;

            $res = q($sourceCon, "SELECT $colList FROM `$table`");
            $batch = []; $BATCH_SIZE = 100;

            while ($row = $res->fetch_assoc()) {
                $vals = [];
                foreach ($common as $c) {
                    $vals[] = "'".$destCon->real_escape_string($row[$c])."'";
                }
                $batch[] = "(".implode(",", $vals).")";

                if (count($batch) >= $BATCH_SIZE) {
                    $sql = "INSERT INTO `$table` ($colList) VALUES ".implode(",", $batch);
                    if ($pk) $sql .= " ON DUPLICATE KEY UPDATE `$pk`=`$pk`";
                    if ($destCon->query($sql)) $insCount += $destCon->affected_rows;
                    else $errCount++;
                    $batch = [];
                }
            }
            if (!empty($batch)) {
                $sql = "INSERT INTO `$table` ($colList) VALUES ".implode(",", $batch);
                if ($pk) $sql .= " ON DUPLICATE KEY UPDATE `$pk`=`$pk`";
                if ($destCon->query($sql)) $insCount += $destCon->affected_rows;
                else $errCount++;
            }

            echo ($errCount === 0)
                ? "✅ Transfer complete for '$table'. Inserted/affected: $insCount."
                : "⚠️ Transfer finished with $errCount error batch(es). Affected: $insCount. Last error: ".$destCon->error;
            exit;
        }

        echo "⚠️ Unknown action.";
    } catch (Throwable $e) {
        echo "❌ ".$e->getMessage();
    }
    exit;
}

/* ---------------------- page render ---------------------- */
$srcTables = tables($sourceCon);
$rows = [];

foreach ($srcTables as $t) {
    $exists = tableExists($destCon, $t);
    $row = [
        'name'          => $t,
        'source_count'  => countSafe($sourceCon, $t),
        'dest_count'    => $exists ? countSafe($destCon, $t) : 0,
        'exists'        => $exists,
        'missing_cols'  => [],
        'extra_cols'    => [],
    ];

    $srcCols = columns($sourceCon, $t);
    $dstCols = $exists ? columns($destCon, $t) : [];

    if ($exists) {
        foreach ($srcCols as $cn => $def) if (!isset($dstCols[$cn])) $row['missing_cols'][$cn] = $def['Type'];
        foreach ($dstCols as $cn => $def) if (!isset($srcCols[$cn])) $row['extra_cols'][$cn]   = $def['Type'];
    }
    $rows[] = $row;
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>DB Transfer & Schema Sync</title>
<style>
body { font-family: system-ui, Arial, sans-serif; background:#fafafa; color:#222; }
table { border-collapse: collapse; width: 95%; margin: 20px auto; box-shadow: 0 1px 4px rgba(0,0,0,.08); background:#fff; }
th, td { border: 1px solid #e5e7eb; padding: 10px; text-align: left; vertical-align: top; }
th { background:#f3f4f6; }
.center { text-align:center; }
.badge { display:inline-block; padding:2px 8px; border-radius:999px; font-size:12px; }
.badge.ok { background:#dcfce7; color:#166534; }
.badge.miss { background:#fee2e2; color:#991b1b; }
.small { font-size:12px; color:#555; }
.code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; background:#f8fafc; padding:2px 6px; border-radius:4px; }
button { padding:6px 10px; border:none; border-radius:6px; cursor:pointer; background:#2563eb; color:#fff; }
button.gray { background:#6b7280; }
button.green { background:#16a34a; }
button.red { background:#dc2626; }
button[disabled]{ opacity:.6; cursor:not-allowed; }
.loader { display:inline-block; width:14px; height:14px; border:2px solid #e5e7eb; border-top:2px solid #374151; border-radius:50%; animation:spin 1s linear infinite; vertical-align:-2px; margin-right:6px; }
@keyframes spin{from{transform:rotate(0)}to{transform:rotate(360deg)}}
.status { width:95%; margin:10px auto; font-family:ui-monospace,monospace; background:#f8fafc; border:1px dashed #cbd5e1; padding:10px; min-height:48px; }
.ctrl { width:95%; margin:0 auto 8px; display:flex; align-items:center; gap:16px; }
.ctrl label { font-size:14px; user-select:none; }
</style>
</head>
<body>

<h2 class="center">Database Table Transfer & Schema Sync</h2>

<div class="ctrl">
  <label><input type="checkbox" id="truncateAll"> Truncate destination table before transfer</label>
  <button class="gray" onclick="transferSelected()">Transfer Selected</button>
</div>

<table>
  <tr>
    <th><input type="checkbox" id="checkAll"></th>
    <th>Table</th>
    <th>Source Rows</th>
    <th>Destination Rows</th>
    <th>Status</th>
    <th>Missing Columns (in Destination)</th>
    <th>Extra Columns (only in Destination)</th>
    <th>Actions</th>
  </tr>
  <?php foreach ($rows as $r): ?>
  <tr>
    <td><input type="checkbox" class="pick" value="<?= htmlspecialchars($r['name']) ?>"></td>
    <td><b><?= htmlspecialchars($r['name']) ?></b></td>
    <td><?= (int)$r['source_count'] ?></td>
    <td><?= (int)$r['dest_count'] ?></td>
    <td>
      <?php if ($r['exists']): ?>
        <span class="badge ok">Exists</span>
      <?php else: ?>
        <span class="badge miss">Missing</span>
      <?php endif; ?>
    </td>
    <td class="small">
      <?php if (!$r['exists']): ?>
        <i>—</i>
      <?php elseif (!empty($r['missing_cols'])): ?>
        <?php foreach ($r['missing_cols'] as $c => $t): ?>
          <div><span class="code"><?= htmlspecialchars($c) ?></span> <span class="small"><?= htmlspecialchars($t) ?></span></div>
        <?php endforeach; ?>
      <?php else: ?>
        <i>None</i>
      <?php endif; ?>
    </td>
    <td class="small">
      <?php if (!$r['exists']): ?>
        <i>—</i>
      <?php elseif (!empty($r['extra_cols'])): ?>
        <?php foreach ($r['extra_cols'] as $c => $t): ?>
          <div><span class="code"><?= htmlspecialchars($c) ?></span> <span class="small"><?= htmlspecialchars($t) ?></span></div>
        <?php endforeach; ?>
      <?php else: ?>
        <i>None</i>
      <?php endif; ?>
    </td>
    <td>
      <?php if (!$r['exists']): ?>
        <button onclick="doAction('create_table','<?= htmlspecialchars($r['name']) ?>', this)">Create Table</button>
      <?php else: ?>
        <?php if (!empty($r['missing_cols'])): ?>
          <button class="green" onclick="doAction('add_columns','<?= htmlspecialchars($r['name']) ?>', this)">Add Missing Columns</button>
        <?php endif; ?>
        <button class="gray" onclick="doAction('transfer_data','<?= htmlspecialchars($r['name']) ?>', this)">Transfer</button>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table>

<div class="status" id="status"></div>

<script>
const $ = s => document.querySelector(s);

$('#checkAll').addEventListener('change', e => {
  document.querySelectorAll('.pick').forEach(cb => cb.checked = e.target.checked);
});

function setBusy(btn, busy=true){
  if(!btn) return;
  if(busy){
    btn.disabled = true;
    btn.dataset.label = btn.innerHTML;
    btn.innerHTML = '<span class="loader"></span>Working...';
  } else {
    btn.disabled = false;
    btn.innerHTML = btn.dataset.label || 'Done';
  }
}

function log(msg){ const box = $('#status'); box.innerHTML += msg + "<br>"; box.scrollTop = box.scrollHeight; }

function doAction(action, table, btn){
  setBusy(btn, true);
  const params = new URLSearchParams();
  params.set('action', action);
  params.set('table', table);
  if(action === 'transfer_data'){
    params.set('truncate', $('#truncateAll').checked ? 1 : 0);
  }
  fetch(location.href, {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: params.toString()
  })
  .then(r => r.text())
  .then(txt => { log(txt); setBusy(btn,false); })
  .catch(err => { log('❌ ' + err); setBusy(btn,false); });
}

function transferSelected(){
  const checked = Array.from(document.querySelectorAll('.pick:checked')).map(cb => cb.value);
  if(checked.length === 0){ log('⚠️ Pick at least one table.'); return; }
  let i=0;
  const next = () => {
    if(i >= checked.length){ log('✅ Done. You can refresh to update counts.'); return; }
    doAction('transfer_data', checked[i++], null);
    setTimeout(next, 300);
  };
  next();
}
</script>

</body>
</html>
