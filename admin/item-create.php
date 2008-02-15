<?php
require dirname(__FILE__) . '/items-common.php';
$errors = array();
$fields = array('title' => '', 'description' => '', 'manufacturer' => '', 'model' => '', 'serial_number' => '', 'manufacture_year' => '');
$images = array(); $id = 0;
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] == 'POST') {
    itemPost();
    $fields = ItemManager::validateFields($_POST, $errors);
    $uploads = itemUploads($errors);
    if (!$errors) {
        try { $manager = itemDb(); $id = $manager->save(0, $fields, $uploads); itemRedirect($id); }
        catch (Exception $e) { itemException($e); }
    }
}
$csrfToken = Csrf::getToken(); $pageTitle = 'Create equipment item';
require dirname(__FILE__) . '/../views/admin/item-form.php';
