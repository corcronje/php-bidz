<?php
require_once dirname(__FILE__) . '/includes/auction_init.php';
require_once dirname(__FILE__) . '/classes/Bidding.php';
try {
    // The account initializer otherwise handles connection failures itself.
    $connection = Database::getConnection();
    require_once dirname(__FILE__) . '/includes/account_init.php';
    $workflow = new AuctionWorkflow($connection);
    $id = auction_input($_GET, 'id');
    $auction = AuctionWorkflow::positiveId($id) ? $workflow->auction($id) : false;
    if (!$auction) {
        header('HTTP/1.1 404 Not Found');
        $errorMessage = 'Auction not found.';
        require dirname(__FILE__) . '/views/layout/error.php';
        exit;
    }
    $user = account_current_user($accountModel);
    $bidder = account_is_active($user) && isset($user['role']) && $user['role'] === 'bidder';
    $availability = AuctionWorkflow::availability($auction['status'], $auction['starts_at'], gmdate('Y-m-d H:i:s'));
    $interest = $bidder ? $workflow->interest($id, $user['id']) : false;
    $csrfToken = $bidder ? Csrf::getToken() : '';
    $lots = $workflow->lots($id);
} catch (PDOException $exception) {
    auction_database_error('auction detail', $exception);
}
$pageTitle = $auction['title'];
require dirname(__FILE__) . '/views/layout/header.php';
require dirname(__FILE__) . '/views/auction_workflow/detail.php';
require dirname(__FILE__) . '/views/layout/footer.php';
