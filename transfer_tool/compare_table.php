<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once 'db_config.php'; // Uses $sourceCon and $destCon

// Handle Replace Operation
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['replace'])) {
    $table = $_POST['table'];
    $id    = $_POST['id'];
    $field = $_POST['field'];
    $value = $_POST['value'];

    $escapedValue = $destCon->real_escape_string($value);
    $query = "UPDATE `$table` SET `$field` = '$escapedValue' WHERE `id` = '$id'";

    if ($destCon->query($query)) {
        echo "<div style='color:green;'>✅ Updated ID $id, field '$field' in <b>$table</b>.</div>";
    } else {
        echo "<div style='color:red;'>❌ Error updating: " . $destCon->error . "</div>";
    }
}

// Fetch table list from source DB
$tables = [];
$tableQuery = $sourceCon->query("SHOW TABLES");
while ($row = $tableQuery->fetch_array()) {
    $tables[] = $row[0];
}

// Store mismatched IDs globally
$mismatched_ids = [];

// Function 1: Compare selected table (componentname + gross_status)
function compareTableRecords($table, $primaryKey = 'id') {
    global $sourceCon, $destCon, $mismatched_ids;

    $sourceResult = $sourceCon->query("SELECT * FROM `$table`");
    $destResult   = $destCon->query("SELECT * FROM `$table`");

    if (!$sourceResult || !$destResult) {
        echo "<div style='color:red;'>Error fetching data from table: $table</div>";
        return;
    }

    $sourceData = [];
    while ($row = $sourceResult->fetch_assoc()) {
        $sourceData[$row[$primaryKey]] = $row;
    }

    $destData = [];
    while ($row = $destResult->fetch_assoc()) {
        $destData[$row[$primaryKey]] = $row;
    }

    $importantFields = ['componentname', 'gross_status'];

    echo "<h3>Comparing Table: <b>$table</b></h3>";
    echo "<table border='1' cellpadding='6' cellspacing='0' style='border-collapse: collapse;'>
    <tr style='background:#f0f0f0; font-weight:bold;'>
        <th rowspan='2'>ID</th>
        <th rowspan='2'>Component Name</th>
        <th rowspan='2'>Gross Status</th>
        <th rowspan='2'>Field</th>
        <th colspan='2'>Value</th>
        <th rowspan='2'>Action</th>
    </tr>
    <tr style='background:#f0f0f0; font-weight:bold;'>
        <th style='color:green;'>Source</th>
        <th style='color:red;'>Destination</th>
    </tr>";

    foreach ($sourceData as $key => $srcRow) {
        if (!isset($destData[$key])) continue;
        $destRow = $destData[$key];

        foreach ($importantFields as $field) {
            if (!isset($srcRow[$field]) || !isset($destRow[$field])) continue;
            if ($srcRow[$field] != $destRow[$field]) {
                $mismatched_ids[] = $key;
                echo "<tr>
                    <td>$key</td>
                    <td>{$srcRow['componentname']}</td>
                    <td>{$srcRow['gross_status']}</td>
                    <td>$field</td>
                    <td style='color:green;'>{$srcRow[$field]}</td>
                    <td style='color:red;'>{$destRow[$field]}</td>
                    <td>
                        <form method='post' style='display:inline;'>
                            <input type='hidden' name='replace' value='1'>
                            <input type='hidden' name='table' value='" . htmlspecialchars($table) . "'>
                            <input type='hidden' name='id' value='" . htmlspecialchars($key) . "'>
                            <input type='hidden' name='field' value='" . htmlspecialchars($field) . "'>
                            <input type='hidden' name='value' value='" . htmlspecialchars($srcRow[$field], ENT_QUOTES) . "'>
                            <button type='submit'>Replace</button>
                        </form>
                    </td>
                </tr>";
            }
        }
    }

    echo "</table><br>";
}

// Function 2: Show only mismatched components that are used in payscale
function compareComponentUsage() {
    global $destCon, $mismatched_ids;

    if (empty($mismatched_ids)) {
        echo "<h3>Component Usage in Payscale</h3>";
        echo "<div>No mismatched components found.</div>";
        return;
    }

    // Get used componenttype_ids
    $usedIDs = [];
    $payscaleQuery = $destCon->query("SELECT DISTINCT componenttype_id FROM jos_app_emp_payscale_config_grid");
    while ($row = $payscaleQuery->fetch_assoc()) {
        $usedIDs[] = $row['componenttype_id'];
    }

    // Intersection of mismatched + used
    $usedAndMismatched = array_intersect($usedIDs, $mismatched_ids);
    if (empty($usedAndMismatched)) {
        echo "<h3>Component Usage in Payscale</h3>";
        echo "<div>No mismatched components are used in payscale.</div>";
        return;
    }

    $ids = implode(",", array_map('intval', $usedAndMismatched));
    $query = "SELECT id, componentname, gross_status FROM jos_app_salarycomponentmaster WHERE id IN ($ids)";
    $result = $destCon->query($query);

    echo "<h3>Mismatched Components Used in Payscale</h3>";
    echo "<table border='1' cellpadding='6' cellspacing='0' style='border-collapse: collapse;'>
        <tr style='background:#e0e0e0; font-weight:bold;'>
            <th>ID</th>
            <th>Component Name</th>
            <th>Gross Status</th>
            <th>Used in Payscale?</th>
            <th>Has Mismatch?</th>
        </tr>";

    while ($row = $result->fetch_assoc()) {
        echo "<tr>
            <td>{$row['id']}</td>
            <td>{$row['componentname']}</td>
            <td>{$row['gross_status']}</td>
            <td>✅ Yes</td>
            <td>✅ Yes</td>
        </tr>";
    }

    echo "</table><br>";
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Compare Table Records</title>
</head>
<body style="font-family: Arial, sans-serif;">
    <h2>Select a Table to Compare</h2>
    <form method="post">
        <label>Select Table: 
            <select name="table" required>
                <option value="">-- Select Table --</option>
                <?php foreach ($tables as $t): ?>
                    <option value="<?= $t ?>" <?= (isset($_POST['table']) && $_POST['table'] === $t) ? 'selected' : '' ?>><?= $t ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Primary Key:
            <input type="text" name="pk" value="<?= $_POST['pk'] ?? 'id' ?>" />
        </label>
        <button type="submit">Compare</button>
    </form>

    <?php
    if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['table']) && !isset($_POST['replace'])) {
        $table = $_POST['table'];
        $pk = $_POST['pk'] ?? 'id';
        compareTableRecords($table, $pk);

        // Show second section only when comparing component master
        if ($table == 'jos_app_salarycomponentmaster') {
            compareComponentUsage();
        }
    }
    ?>
</body>
</html>
