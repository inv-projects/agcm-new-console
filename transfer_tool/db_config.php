<?php
// Source DB (has data)
//$sourceHost = 'localhost';
//$sourceUser = 'inv18_abdemo4';
//$sourcePass = 'E3KywAMs!YvF';
//$sourceDB   = 'inv18_abdemo5';


$sourceHost = 'localhost';
$sourceUser = 'agcm89_erpconsole2025';
$sourcePass = 'MvLB5jupj)J@NscV';
$sourceDB   = 'agcm89_erpconsole2025';

// Destination DB (empty or target)
$destHost   = 'localhost';
$destUser   = 'agcm89_erp';
$destPass   = 'SZR-NPzT;H[&';
$destDB     = 'agcm89_erp';

// Connections
$sourceCon = new mysqli($sourceHost, $sourceUser, $sourcePass, $sourceDB);
$destCon   = new mysqli($destHost, $destUser, $destPass, $destDB);

if ($sourceCon->connect_error) die("Source DB Error: " . $sourceCon->connect_error);
if ($destCon->connect_error) die("Destination DB Error: " . $destCon->connect_error);
?>
