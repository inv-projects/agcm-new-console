<?php
// upload_candidate_temp.php – AJAX temp upload for candidate form

@ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . '/includes/initialize.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => false, 'message' => 'Invalid request method.']);
    exit;
}

if (empty($_FILES['file']) || !is_array($_FILES['file'])) {
    echo json_encode(['status' => false, 'message' => 'No file received.']);
    exit;
}

$f = $_FILES['file'];

// map for field → max size + allowed extensions
$field = $_POST['upload_field'] ?? '';
$rules = [
    'photo-input' => ['max' => 300 * 1024, 'ext' => ['jpg','jpeg','png']],
    'slip-input'  => ['max' => 300 * 1024, 'ext' => ['jpg','jpeg','png','pdf']],
    'cv-input'    => ['max' => 1024 * 1024, 'ext' => ['jpg','jpeg','png','pdf']],
];

if (!isset($rules[$field])) {
    echo json_encode(['status' => false, 'message' => 'Invalid upload field.']);
    exit;
}

$maxBytes   = $rules[$field]['max'];
$allow_exts = $rules[$field]['ext'];

if ($f['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['status' => false, 'message' => 'Upload error, code: '.$f['error']]);
    exit;
}

if ($f['size'] > $maxBytes) {
    $mb = round($maxBytes / (1024*1024), 2);
    echo json_encode(['status' => false, 'message' => "File too large. Max {$mb} MB allowed."]);
    exit;
}

$ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
if (!in_array($ext, $allow_exts, true)) {
    echo json_encode(['status' => false, 'message' => 'Invalid file type.']);
    exit;
}

// temp folder (you can keep it under uploads/candidate_temp/)
$upload_dir = __DIR__ . '/uploads/candidate_temp';
if (!is_dir($upload_dir) && !mkdir($upload_dir, 0775, true)) {
    echo json_encode(['status' => false, 'message' => 'Unable to create temp folder.']);
    exit;
}

// generate random token filename – no original name in URL
$token = bin2hex(random_bytes(16)) . '.' . $ext;
$dest  = $upload_dir . '/' . $token;

if (!move_uploaded_file($f['tmp_name'], $dest)) {
    echo json_encode(['status' => false, 'message' => 'Failed to save file.']);
    exit;
}

$sizeHuman = round($f['size'] / 1024, 1) . ' KB';

echo json_encode([
    'status'     => true,
    'token'      => $token,
    'size'       => (int)$f['size'],
    'size_human' => $sizeHuman,
]);
exit;
