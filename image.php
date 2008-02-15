<?php
require_once dirname(__FILE__) . '/includes/bootstrap.php';
require_once dirname(__FILE__) . '/includes/account_helpers.php';
require_once dirname(__FILE__) . '/includes/ItemManager.php';

function publicImageNotFound()
{
    header('HTTP/1.1 404 Not Found');
    exit;
}

$id = isset($_GET['id']) && is_string($_GET['id']) ? $_GET['id'] : '';
if (!preg_match('/\A[1-9][0-9]{0,9}\z/', $id) ||
    (strlen($id) == 10 && strcmp($id, '4294967295') > 0)) {
    publicImageNotFound();
}

try {
    $manager = new ItemManager(Database::getConnection());
    $image = $manager->publicImage($id);
    if (!$image || $image['mime_type'] !== 'image/jpeg') publicImageNotFound();
    $path = ItemManager::imagePath($image['storage_path'], false);
    $file = @fopen($path, 'rb');
    if (!$file) throw new ItemException('Public image file is unavailable.');
    $stat = fstat($file);
    if ($stat === false || $stat['size'] != $image['byte_size']) {
        fclose($file);
        throw new ItemException('Public image file is unavailable.');
    }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . $stat['size']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    fpassthru($file);
    fclose($file);
} catch (PDOException $exception) {
    account_log_exception('public image delivery', $exception);
    header('HTTP/1.1 500 Internal Server Error');
    $errorMessage = 'The image service is temporarily unavailable.';
    require dirname(__FILE__) . '/views/layout/error.php';
} catch (Exception $exception) {
    account_log_exception('public image delivery', $exception);
    header('HTTP/1.1 500 Internal Server Error');
    $errorMessage = 'The image service is temporarily unavailable.';
    require dirname(__FILE__) . '/views/layout/error.php';
}
