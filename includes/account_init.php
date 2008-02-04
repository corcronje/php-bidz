<?php

require_once dirname(__FILE__) . '/account_helpers.php';
require_once dirname(__FILE__) . '/../models/Account.php';
require_once dirname(__FILE__) . '/../controllers/AccountController.php';

if (!account_start_session()) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('The session could not be started.');
}

try {
    require_once dirname(__FILE__) . '/bootstrap.php';
    $accountModel = new Account(Database::getConnection());
    $accountController = new AccountController($accountModel);
} catch (Exception $e) {
    account_log_exception('initialization', $e);
    header('HTTP/1.1 500 Internal Server Error');
    exit('The account service is unavailable due to a database error.');
}
