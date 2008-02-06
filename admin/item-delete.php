<?php
require dirname(__FILE__) . '/items-common.php';
itemPost();
$id = isset($_POST['item_id']) ? itemId($_POST['item_id']) : 0;
if (!$id) itemError('Item not found.', '404 Not Found');
try { $manager = itemDb(); $manager->deleteItem($id); }
catch (Exception $e) { itemException($e); }
header('Location: items.php'); exit;
