<?php
require_once dirname(__FILE__) . '/includes/account_init.php';
require_once dirname(__FILE__) . '/includes/auction_init.php';
require_once dirname(__FILE__) . '/classes/Bidding.php';
try {
    $user = account_require_role($accountModel, 'bidder');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('HTTP/1.1 405 Method Not Allowed');
        header('Allow: POST');
        $errorMessage = 'Bids must be submitted by POST.';
    } elseif (!Csrf::validate(auction_input($_POST, 'csrf_token'))) {
        header('HTTP/1.1 403 Forbidden');
        $errorMessage = 'Invalid security token. Please return to the auction and try again.';
    } else {
        try {
            $itemId = auction_input($_POST, 'item_id');
            if (!AuctionWorkflow::positiveId($itemId)) {
                throw new InvalidArgumentException('Invalid item.');
            }
            $bidding = new Bidding(Database::getConnection());
            $bidding->place($itemId, $user['id'], auction_input($_POST, 'amount_zar'));
            $pageTitle = 'Bid placed';
            $message = 'Your bid was placed successfully.';
            require dirname(__FILE__) . '/views/layout/header.php';
            require dirname(__FILE__) . '/views/bidding/result.php';
            require dirname(__FILE__) . '/views/layout/footer.php';
            exit;
        } catch (InvalidArgumentException $exception) {
            header('HTTP/1.1 400 Bad Request');
            $errorMessage = $exception->getMessage();
        }
    }
    require dirname(__FILE__) . '/views/layout/error.php';
} catch (PDOException $exception) {
    auction_database_error('bid placement', $exception);
}
