<?php
require dirname(__FILE__) . '/items-common.php';
itemPost();
$id = isset($_POST['item_id']) ? itemId($_POST['item_id']) : 0;
$imageId = isset($_POST['image_id']) ? itemId($_POST['image_id']) : 0;
if (!$id || !$imageId) itemError('Image not found.', '404 Not Found');
$errors = array();
foreach ($_FILES as $key => $unused) {
    if ($key !== 'image') $errors[] = 'Unexpected image upload.';
}
$upload = isset($_FILES['image']) ? ItemManager::validateUpload($_FILES['image'], $errors) : false;
if (!$upload && !$errors) $errors[] = 'Choose a JPEG image to replace the existing image.';
if ($errors) itemError(implode(' ', $errors), '400 Bad Request');
try { $manager = itemDb(); $manager->changeImage($id, $imageId, $upload); }
catch (Exception $e) { itemException($e); }
itemRedirect($id);
