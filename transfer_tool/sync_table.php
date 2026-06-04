<?php
@ini_set('display_errors', 1);
@ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include 'db_config.php';

$table = $_POST['table'] ?? '';
$action = $_POST['action'] ?? '';

if ($table == '') die("❌ Table not provided.");

if ($action == 'create') {
    $res = $sourceCon->query("SHOW CREATE TABLE `$table`");
    $row = $res->fetch_assoc();
    $createSQL = $row['Create Table'];

    if ($destCon->query($createSQL)) {
        echo "✅ Table '$table' created successfully.";
    } else {
        echo "❌ Error creating table '$table': " . $destCon->error;
    }
    exit;
}

if ($action == 'add_fields') {
    $srcCols = $sourceCon->query("SHOW COLUMNS FROM `$table`");
    $destCols = $destCon->query("SHOW COLUMNS FROM `$table`");

    $destFields = [];
    while ($d = $destCols->fetch_assoc()) {
        $destFields[] = $d['Field'];
    }

    $added = 0;
    while ($s = $srcCols->fetch_assoc()) {
        if (!in_array($s['Field'], $destFields)) {
            $col = "`{$s['Field']}` {$s['Type']}";
            if ($s['Null'] === "NO") $col .= " NOT NULL";
            if ($s['Default'] !== null) $col .= " DEFAULT '" . $s['Default'] . "'";
            if ($s['Extra']) $col .= " " . $s['Extra'];
            $sql = "ALTER TABLE `$table` ADD COLUMN $col";
            if ($destCon->query($sql)) $added++;
            else echo "❌ {$destCon->error}<br>";
        }
    }
    echo "✅ Added $added missing fields in '$table'.";
    exit;
}

echo "⚠️ Unknown action.";
