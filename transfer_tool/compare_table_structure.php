<?php
@ini_set('display_errors', 1);
@ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include 'db_config.php';

function getTables($con) {
    $tables = [];
    $res = $con->query("SHOW TABLES");
    while ($row = $res->fetch_array()) {
        $tables[] = $row[0];
    }
    return $tables;
}

function getColumns($con, $table) {
    $cols = [];
    $res = $con->query("SHOW COLUMNS FROM `$table`");
    while ($row = $res->fetch_assoc()) {
        $cols[$row['Field']] = $row;
    }
    return $cols;
}

$sourceTables = getTables($sourceCon);
$destTables = getTables($destCon);

$comparisons = [];

foreach ($sourceTables as $table) {
    $tableInfo = [
        'exists_in_dest' => in_array($table, $destTables),
        'missing_fields' => [],
        'extra_fields' => [],
    ];

    if ($tableInfo['exists_in_dest']) {
        $srcCols = getColumns($sourceCon, $table);
        $destCols = getColumns($destCon, $table);

        foreach ($srcCols as $colName => $colDef) {
            if (!isset($destCols[$colName])) {
                $tableInfo['missing_fields'][$colName] = $colDef;
            }
        }

        foreach ($destCols as $colName => $colDef) {
            if (!isset($srcCols[$colName])) {
                $tableInfo['extra_fields'][$colName] = $colDef;
            }
        }
    }

    $comparisons[$table] = $tableInfo;
}
?>

<!DOCTYPE html>
<html>
<head>
<title>DB Compare Tool</title>
<style>
body { font-family: Arial, sans-serif; background: #fafafa; color: #333; }
table { border-collapse: collapse; width: 95%; margin: 20px auto; box-shadow: 0 0 4px rgba(0,0,0,0.1); }
th, td { border: 1px solid #ccc; padding: 8px; text-align: left; }
th { background: #f4f4f4; }
.missing { background: #ffe8e8; color: #a00; }
.extra { background: #e8f8ff; color: #007; }
.center { text-align: center; }
button { padding: 6px 12px; cursor: pointer; border: none; border-radius: 4px; background: #0066cc; color: #fff; transition: 0.2s; }
button:hover { background: #004999; }
.loader {
    border: 2px solid #f3f3f3;
    border-top: 2px solid #555;
    border-radius: 50%;
    width: 14px;
    height: 14px;
    animation: spin 1s linear infinite;
    display: inline-block;
    vertical-align: middle;
    margin-right: 5px;
}
@keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }

/* popup modal */
#popup {
    display: none;
    position: fixed;
    top: 50%; left: 50%;
    transform: translate(-50%, -50%);
    background: #fff;
    border: 2px solid #333;
    padding: 20px 30px;
    box-shadow: 0 0 10px rgba(0,0,0,0.2);
    z-index: 999;
    border-radius: 8px;
}
#popup.success { border-color: #1a8a34; color: #1a8a34; }
#popup.error { border-color: #cc0000; color: #cc0000; }
#popup button { background: #333; color: #fff; border: none; padding: 6px 12px; border-radius: 5px; cursor: pointer; margin-top: 10px; }
#overlay {
    display: none;
    position: fixed;
    top: 0; left: 0;
    width: 100%; height: 100%;
    background: rgba(0,0,0,0.4);
    z-index: 998;
}
</style>
</head>
<body>

<h2 class="center">🔍 Database Table & Field Comparison</h2>
<table>
<tr>
    <th>Table Name</th>
    <th>Status</th>
    <th>Missing Fields in Destination</th>
    <th>Extra Fields in Destination</th>
    <th>Action</th>
</tr>

<?php foreach ($comparisons as $table => $info): ?>
<tr>
    <td><strong><?= htmlspecialchars($table) ?></strong></td>
    <td>
        <?php if (!$info['exists_in_dest']): ?>
            <span style="color:red;">❌ Table Missing</span>
        <?php else: ?>
            <span style="color:green;">✅ Exists</span>
        <?php endif; ?>
    </td>
    <td>
        <?php if (!$info['exists_in_dest']): ?>
            <em>Entire table missing</em>
        <?php elseif (!empty($info['missing_fields'])): ?>
            <?php foreach ($info['missing_fields'] as $f => $d): ?>
                <div class="missing"><?= $f ?> <pre><?= htmlspecialchars($d['Type']) ?></pre></div>
            <?php endforeach; ?>
        <?php else: ?>
            <em>None</em>
        <?php endif; ?>
    </td>
    <td>
        <?php if ($info['exists_in_dest'] && !empty($info['extra_fields'])): ?>
            <?php foreach ($info['extra_fields'] as $f => $d): ?>
                <div class="extra"><?= $f ?> <pre><?= htmlspecialchars($d['Type']) ?></pre></div>
            <?php endforeach; ?>
        <?php else: ?>
            <em>None</em>
        <?php endif; ?>
    </td>
    <td>
        <?php if (!$info['exists_in_dest']): ?>
            <button onclick="syncTable('<?= $table ?>','create', this)">Create Table</button>
        <?php elseif (!empty($info['missing_fields'])): ?>
            <button onclick="syncTable('<?= $table ?>','add_fields', this)">Add Missing Fields</button>
        <?php else: ?>
            <em>No action needed</em>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>
</table>

<div id="overlay"></div>
<div id="popup">
  <div id="popupMessage"></div>
  <button onclick="closePopup()">OK</button>
</div>

<script>
function syncTable(table, action, button) {
    button.disabled = true;
    const originalText = button.innerHTML;
    button.innerHTML = '<span class="loader"></span>Working...';

    fetch('sync_table.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'table=' + encodeURIComponent(table) + '&action=' + action
    })
    .then(res => res.text())
    .then(txt => {
        button.disabled = false;
        button.innerHTML = originalText;
        if (txt.toLowerCase().includes('✅')) showPopup(txt, 'success');
        else showPopup(txt, 'error');
    })
    .catch(err => {
        button.disabled = false;
        button.innerHTML = originalText;
        showPopup("❌ " + err, 'error');
    });
}

function showPopup(message, type) {
    const popup = document.getElementById('popup');
    const overlay = document.getElementById('overlay');
    popup.className = type;
    document.getElementById('popupMessage').innerHTML = message;
    popup.style.display = 'block';
    overlay.style.display = 'block';
}

function closePopup() {
    document.getElementById('popup').style.display = 'none';
    document.getElementById('overlay').style.display = 'none';
    location.reload();
}
</script>

</body>
</html>
