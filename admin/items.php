<?php
require dirname(__FILE__) . '/items-common.php';
try { $manager = itemDb(); $items = $manager->all(); } catch (Exception $e) { itemException($e); }
$pageTitle = 'Equipment items';
require dirname(__FILE__) . '/../views/admin/items.php';
