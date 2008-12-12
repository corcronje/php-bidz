<?php
define('ACCOUNT_LOGIN_URL', '../login.php');
require_once dirname(__FILE__) . '/../includes/account_init.php';
require_once dirname(__FILE__) . '/../includes/ItemManager.php';
Auth::requireAdmin();

function itemEscape($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function itemError($message, $status)
{
    header('HTTP/1.1 ' . $status);
    $pageTitle = 'Item administration';
    require dirname(__FILE__) . '/../views/admin/error.php';
    exit;
}
function itemException($e)
{
    if ($e instanceof ItemNotFoundException) itemError($e->getMessage(), '404 Not Found');
    if ($e instanceof ItemConflictException) itemError($e->getMessage(), '409 Conflict');
    if ($e instanceof ItemException) itemError($e->getMessage(), '500 Internal Server Error');
    error_log('Item administration failed: ' . $e->getMessage());
    itemError('The operation failed. No success was reported; please contact the administrator.', '500 Internal Server Error');
}
function itemDb()
{
    $db = Database::getConnection();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return new ItemManager($db);
}
function itemId($value)
{
    if (!is_string($value) || !preg_match('/\A[1-9][0-9]*\z/', $value) || (float) $value > PHP_INT_MAX) return 0;
    return (int) $value;
}
function itemPost()
{
    if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] != 'POST') itemError('POST required.', '405 Method Not Allowed');
    $length = isset($_SERVER['CONTENT_LENGTH']) ? $_SERVER['CONTENT_LENGTH'] : 0;
    if (ItemManager::postTooLarge($length, ini_get('post_max_size'))) itemError('The request exceeds the server post_max_size limit. No changes were made.', '413 Request Entity Too Large');
    if (!isset($_POST['csrf_token']) || !is_string($_POST['csrf_token']) || !Csrf::validate($_POST['csrf_token'])) itemError('Invalid or expired CSRF token.', '403 Forbidden');
}
function itemUploads(&$errors)
{
    $uploads = array();
    foreach ($_FILES as $key => $unused) {
        if (!preg_match('/\Aimage_[1-5]\z/', $key)) $errors[] = 'Unexpected image upload.';
    }
    for ($i = 1; $i <= 5; $i++) {
        $key = 'image_' . $i;
        if (isset($_FILES[$key])) {
            $upload = ItemManager::validateUpload($_FILES[$key], $errors);
            if ($upload !== false) $uploads[] = $upload;
        }
    }
    return $uploads;
}
function itemRedirect($id)
{
    header('Location: item-edit.php?id=' . (int) $id);
    exit;
}
