<?php
require dirname(__FILE__) . '/items-common.php';
itemPost();
$id = isset($_POST['item_id']) ? itemId($_POST['item_id']) : 0;
$imageId = isset($_POST['image_id']) ? itemId($_POST['image_id']) : 0;
if (!$id || !$imageId) itemError('Image not found.', '404 Not Found');
try { $manager = itemDb(); $manager->changeImage($id, $imageId, null); }
catch (Exception $e) { itemException($e); }
itemRedirect($id);
