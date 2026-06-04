<?php
include 'db_config.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

$table = isset($_POST['table']) ? $sourceCon->real_escape_string($_POST['table']) : '';
$truncate = isset($_POST['truncate']) ? intval($_POST['truncate']) : 0;

if (!$table) {
    echo "❌ Invalid table name.";
    exit;
}

// Truncate destination table if requested
if ($truncate) {
    $destCon->query("TRUNCATE TABLE `$table`");
    echo "🗑️ Truncated '$table'.<br>";
}

// Get columns from source
$srcCols = [];
$res = $sourceCon->query("SHOW COLUMNS FROM `$table`");
while ($row = $res->fetch_assoc()) {
    $srcCols[] = $row['Field'];
}

// Get columns from destination
$destCols = [];
$res2 = $destCon->query("SHOW COLUMNS FROM `$table`");
while ($row = $res2->fetch_assoc()) {
    $destCols[] = $row['Field'];
}

// Get intersection
$commonCols = array_intersect($srcCols, $destCols);
if (empty($commonCols)) {
    echo "❌ No common columns found between source and destination.";
    exit;
}
$columnList = "`" . implode("`, `", $commonCols) . "`";

// Auto-detect primary key
$primaryKey = 'id'; // fallback
$pkRes = $destCon->query("SHOW KEYS FROM `$table` WHERE Key_name = 'PRIMARY'");
if ($pkRes && $pkRow = $pkRes->fetch_assoc()) {
    $primaryKey = $pkRow['Column_name'];
}

// Fetch data from source
$data = $sourceCon->query("SELECT * FROM `$table`");
if (!$data || $data->num_rows === 0) {
    echo "⚠️ No data found in '$table'.<br>";
    exit;
}

$inserted = 0;
$skipped = 0;

while ($row = $data->fetch_assoc()) {
    // Skip if already exists in destination
    if (!isset($row[$primaryKey])) {
        echo "⚠️ Skipping row – missing primary key '$primaryKey'.<br>";
        continue;
    }
    $idValue = $destCon->real_escape_string($row[$primaryKey]);
    $checkExist = $destCon->query("SELECT COUNT(*) as cnt FROM `$table` WHERE `$primaryKey` = '$idValue'");
    $exists = $checkExist ? $checkExist->fetch_assoc()['cnt'] : 0;

    if ($exists > 0) {
        $skipped++;
        continue;
    }

    // Build insert for only common columns
    $values = [];
    foreach ($commonCols as $col) {
        $values[] = "'" . $destCon->real_escape_string($row[$col]) . "'";
    }

    $insertQuery = "INSERT INTO `$table` ($columnList) VALUES (" . implode(",", $values) . ")";
    if (!$destCon->query($insertQuery)) {
        echo "❌ Insert failed for $primaryKey = $idValue: " . $destCon->error . "<br>";
        continue;
    } else {
        $inserted++;
    }
}

echo "✅ Transferred $inserted row(s) from '$table'. ";
if ($skipped > 0) echo "⛔ Skipped $skipped duplicate(s).<br>";
