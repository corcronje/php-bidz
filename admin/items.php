<?php
require dirname(__FILE__) . '/items-common.php';
if (isset($_GET['search']) && !is_string($_GET['search'])) itemError('Invalid search.', '400 Bad Request');
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
try {
    $withoutImages = ItemManager::withoutImagesFilter($_GET);
} catch (InvalidArgumentException $e) {
    itemError($e->getMessage(), '400 Bad Request');
}
try { $manager = itemDb(); $items = $manager->all($search, $withoutImages); } catch (Exception $e) { itemException($e); }
$pageTitle = 'Equipment items';
require dirname(__FILE__) . '/../views/admin/items.php';
