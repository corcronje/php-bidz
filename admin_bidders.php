<?php
require_once dirname(__FILE__) . '/includes/account_init.php';
require_once dirname(__FILE__) . '/models/AdminBidder.php';

try {
    Auth::requireAdmin();
    header('Cache-Control: no-store, private');
    $bidderModel = new AdminBidder(Database::getConnection());
    $bidders = $bidderModel->all();
    $csrf = Csrf::getToken();
} catch (Exception $e) {
    account_log_exception('admin bidder list', $e);
    header('HTTP/1.1 500 Internal Server Error');
    exit('The bidder service is unavailable.');
}
require dirname(__FILE__) . '/views/admin_bidders.php';
