<?php
declare(strict_types=1);
require __DIR__ . '/common.php';
admin();
method('POST');

$roomId = filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
if ($roomId < 1) out(['message' => 'Choose a room before uploading photos.'], 422);
$roomQuery = db()->prepare('SELECT id,name,photo_url FROM rooms WHERE id=?');
$roomQuery->execute([$roomId]);
$room = $roomQuery->fetch();
if (!$room) out(['message' => 'Room not found.'], 404);

$files = $_FILES['files'] ?? null;
if (!is_array($files) || !isset($files['name']) || !is_array($files['name'])) {
    out(['message' => 'Select one or more image files.'], 422);
}
$count = count($files['name']);
if ($count < 1 || $count > 8) out(['message' => 'Upload between 1 and 8 images at a time.'], 422);

$mimeToExtension = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
$folder = __DIR__ . '/../uploads/rooms';
if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
    out(['message' => 'Could not create the room photo folder.'], 500);
}
if (!is_writable($folder)) out(['message' => 'The room photo folder is not writable.'], 500);

$stored = [];
$finfo = new finfo(FILEINFO_MIME_TYPE);
for ($index=0; $index<$count; $index++) {
    $error = (int)($files['error'][$index] ?? UPLOAD_ERR_NO_FILE);
    $tmpName = (string)($files['tmp_name'][$index] ?? '');
    $size = (int)($files['size'][$index] ?? 0);
    if ($error !== UPLOAD_ERR_OK || $size < 1 || $size > 8 * 1024 * 1024 || !is_uploaded_file($tmpName)) {
        out(['message' => 'Each image must be smaller than 8 MB and upload successfully.'], 422);
    }
    $mime = $finfo->file($tmpName) ?: '';
    if (!isset($mimeToExtension[$mime])) out(['message' => 'Use JPG, PNG or WebP images.'], 422);
    $dimensions = @getimagesize($tmpName);
    if (!$dimensions || $dimensions[0] < 64 || $dimensions[1] < 64 || $dimensions[0] > 8000 || $dimensions[1] > 8000) {
        out(['message' => 'Image dimensions must be between 64 and 8000 pixels.'], 422);
    }
    $filename = bin2hex(random_bytes(16)) . '.' . $mimeToExtension[$mime];
    if (!move_uploaded_file($tmpName, $folder . DIRECTORY_SEPARATOR . $filename)) {
        out(['message' => 'Could not save an uploaded image.'], 500);
    }
    $stored[] = '/uploads/rooms/' . $filename;
}

$pdo = db();
$pdo->beginTransaction();
try {
    $sortQuery = $pdo->prepare('SELECT COALESCE(MAX(sort_order),-1)+1 FROM room_gallery WHERE room_id=?');
    $sortQuery->execute([$roomId]);
    $sortOrder = (int)$sortQuery->fetchColumn();
    $insert = $pdo->prepare('INSERT INTO room_gallery(room_id,image_url,alt_text,sort_order) VALUES(?,?,?,?)');
    foreach ($stored as $offset=>$url) {
        $insert->execute([$roomId,$url,$room['name'].' — фото '.($offset+1),$sortOrder+$offset]);
    }
    if (!empty($_POST['main_photo']) && $stored) {
        $pdo->prepare('UPDATE rooms SET photo_url=? WHERE id=?')->execute([$stored[0],$roomId]);
    }
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $exception;
}

out(['message'=>'Photos uploaded.','urls'=>$stored]);
