<?php
require_once dirname(__FILE__) . '/includes/account_init.php';
require_once dirname(__FILE__) . '/models/AdminBidder.php';
require_once dirname(__FILE__) . '/controllers/AdminBidderController.php';

try {
    $user = Auth::requireAdmin();
    header('Cache-Control: no-store, private');
    $bidderModel = new AdminBidder(Database::getConnection());
    try {
        $search = AdminBidderController::searchTerm($_GET);
    } catch (InvalidArgumentException $exception) {
        header('HTTP/1.1 400 Bad Request');
        exit($exception->getMessage());
    }
    try {
        $blocked = AdminBidderController::statusFilter($_GET);
    } catch (InvalidArgumentException $exception) {
        header('HTTP/1.1 400 Bad Request');
        exit($exception->getMessage());
    }
    $bidders = $bidderModel->all($search, $blocked);
    $csrf = Csrf::getToken();
} catch (Exception $e) {
    account_log_exception('admin bidder list', $e);
    header('HTTP/1.1 500 Internal Server Error');
    exit('The bidder service is unavailable.');
}
$pageTitle = 'Manage bidders';
require dirname(__FILE__) . '/views/layout/header.php';
require dirname(__FILE__) . '/views/admin_bidders.php';
require dirname(__FILE__) . '/views/layout/footer.php';
