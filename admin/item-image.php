<?php
require dirname(__FILE__) . '/items-common.php';
$id = isset($_GET['id']) ? itemId($_GET['id']) : 0;
if (!$id) itemError('Image not found.', '404 Not Found');
try {
    $manager = itemDb(); $image = $manager->image($id);
    if (!$image || $image['mime_type'] !== 'image/jpeg') itemError('Image not found.', '404 Not Found');
    $path = ItemManager::imagePath($image['storage_path'], false);
    $file = @fopen($path, 'rb');
    if (!$file) throw new ItemException('Image file is unavailable.');
    $stat = fstat($file);
    if ($stat === false || $stat['size'] != $image['byte_size']) { fclose($file); throw new ItemException('Image file is unavailable.'); }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . $stat['size']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    fpassthru($file); fclose($file);
} catch (Exception $e) { itemException($e); }
