<?php
require dirname(__FILE__) . '/items-common.php';
if (isset($_GET['search']) && !is_string($_GET['search'])) itemError('Invalid search.', '400 Bad Request');
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
try { $manager = itemDb(); $items = $manager->all($search); } catch (Exception $e) { itemException($e); }
$pageTitle = 'Equipment items';
require dirname(__FILE__) . '/../views/admin/items.php';
