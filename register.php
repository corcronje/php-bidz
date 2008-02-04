<?php
require_once dirname(__FILE__) . '/includes/account_init.php';

$errors = array();
$data = array('first_name' => '', 'last_name' => '', 'email' => '', 'company' => '',
    'phone' => '', 'address_line1' => '', 'address_line2' => '', 'city' => '',
    'region' => '', 'postal_code' => '', 'country' => '');
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!account_csrf_valid(isset($_POST['csrf']) ? $_POST['csrf'] : null)) {
            $errors[] = 'Your form expired. Please try again.';
        } else {
            $errors = $accountController->register($_POST, $data);
            if (!count($errors)) {
                header('Location: login.php?registered=1');
                exit;
            }
        }
    }
    $csrf = account_csrf_token();
} catch (Exception $e) {
    account_log_exception('registration form', $e);
    header('HTTP/1.1 500 Internal Server Error');
    exit('The registration form is unavailable due to a system error.');
}
require dirname(__FILE__) . '/views/register.php';
