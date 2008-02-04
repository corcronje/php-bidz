<?php
require_once dirname(__FILE__) . '/includes/account_init.php';

$error = '';
$email = '';
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
        if (!account_csrf_valid(isset($_POST['csrf']) ? $_POST['csrf'] : null)) {
            $error = 'Your form expired. Please try again.';
        } else {
            $error = $accountController->login($_POST);
            if ($error === '') {
                header('Location: account.php');
                exit;
            }
        }
    }
    $csrf = account_csrf_token();
} catch (Exception $e) {
    account_log_exception('sign-in form', $e);
    header('HTTP/1.1 500 Internal Server Error');
    exit('The sign-in form is unavailable due to a system error.');
}
require dirname(__FILE__) . '/views/login.php';
