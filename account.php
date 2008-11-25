<?php
require_once dirname(__FILE__) . '/includes/account_init.php';

try {
    $user = Auth::requireLogin();
    $csrf = Csrf::getToken();
    if ($user['role'] === 'bidder') {
        require_once dirname(__FILE__) . '/includes/auction_init.php';
        $workflow = new AuctionWorkflow(Database::getConnection());
        $searchText = auction_account_search_filter($_GET);
        $bidHistorySearch = auction_bid_history_search_filter($_GET);
        $auctions = $workflow->bidderAuctions($user['id'], $searchText);
        $bidHistory = $workflow->bidderBidHistory($user['id'], $bidHistorySearch);
        $nowUtc = gmdate('Y-m-d H:i:s');
    }
} catch (InvalidArgumentException $e) {
    header('HTTP/1.1 400 Bad Request');
    $errorMessage = $e->getMessage();
    require dirname(__FILE__) . '/views/layout/error.php';
    exit;
} catch (Exception $e) {
    account_log_exception('protected account page', $e);
    header('HTTP/1.1 500 Internal Server Error');
    exit('The account service is unavailable due to a system or database error.');
}
$pageTitle = 'Account';
require dirname(__FILE__) . '/views/layout/header.php';
require dirname(__FILE__) . '/views/account.php';
require dirname(__FILE__) . '/views/layout/footer.php';
