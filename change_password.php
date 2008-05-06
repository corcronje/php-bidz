<?php
require_once dirname(__FILE__) . '/includes/account_init.php';

$errors = array();
$success = false;
try {
    Auth::requireLogin();
    header('Cache-Control: no-store, private');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $errors = $accountController->changePassword($_SERVER['REQUEST_METHOD'], $_POST);
        $success = count($errors) === 0;
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        header('Allow: GET, POST');
        header('HTTP/1.1 405 Method Not Allowed');
        exit('Method not allowed.');
    }
    $csrf = Csrf::getToken();
} catch (Exception $e) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('The password change service is unavailable due to a system or database error.');
}
require dirname(__FILE__) . '/views/change_password.php';
