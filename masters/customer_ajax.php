<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/initialize.php';

$type = (string)($_POST['type'] ?? '');
$id   = (int)($_POST['id'] ?? 0);

$map = [
  'state'    => ['jos_crm_mstates',   'countryid'],
  'district' => ['jos_crm_district',  'stateid'],
  'taluka'   => ['jos_crm_mcitys',    'districtid'],
  'locality' => ['jos_crm_locality',  'talukaid'],
];

if (!isset($map[$type])) {
  header('Content-Type: application/json');
  echo json_encode([]);  
  exit;
}

[$table, $col] = $map[$type];

$sql = "SELECT id, name FROM {$table} WHERE {$col}=? ORDER BY name";
$stmt = $con->prepare($sql);
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();

$out = [];
while ($r = $res->fetch_assoc()) {
  $out[] = ['id' => $r['id'], 'name' => $r['name']];
}

$stmt->close();

header('Content-Type: application/json');
echo json_encode($out);
