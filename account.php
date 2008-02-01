<?php
require_once dirname(__FILE__) . '/includes/account_init.php';

try {
    $user = Auth::requireLogin();
    $csrf = Csrf::getToken();
} catch (Exception $e) {
    account_log_exception('protected account page', $e);
    header('HTTP/1.1 500 Internal Server Error');
    exit('The account service is unavailable due to a system or database error.');
}
require dirname(__FILE__) . '/views/account.php';
