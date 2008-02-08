<?php
require dirname(__FILE__) . '/items-common.php';
$id = isset($_GET['id']) ? itemId($_GET['id']) : 0;
if (!$id) itemError('Item not found.', '404 Not Found');
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] == 'POST') itemPost();
try {
    $manager = itemDb(); $fields = $manager->item($id, false);
    if (!$fields) itemError('Item not found.', '404 Not Found');
    $images = $manager->images($id); $errors = array();
    if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] == 'POST') {
        $fields = ItemManager::validateFields($_POST, $errors);
        $uploads = itemUploads($errors);
        if (count($images) + count($uploads) > ItemManager::MAX_IMAGES) $errors[] = 'An item may have at most five images.';
        if (!$errors) { $manager->save($id, $fields, $uploads); itemRedirect($id); }
    }
} catch (Exception $e) { itemException($e); }
$csrfToken = Csrf::getToken(); $pageTitle = 'Edit equipment item';
require dirname(__FILE__) . '/../views/admin/item-form.php';
