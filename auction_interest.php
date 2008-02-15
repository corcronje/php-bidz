<?php
require_once dirname(__FILE__) . '/includes/auction_init.php';
try {
    // The account initializer otherwise handles connection failures itself.
    $connection = Database::getConnection();
    require_once dirname(__FILE__) . '/includes/account_init.php';
    $user = Auth::requireLogin();
    $id = auction_input($_POST, 'auction_id');
    $errorMessage = '';
    if ($_SERVER['REQUEST_METHOD'] != 'POST' || !Csrf::validate(auction_input($_POST, 'csrf_token'))) {
        $errorMessage = 'Invalid request or security token.';
    } elseif (!account_is_active($user) || !isset($user['role']) || $user['role'] !== 'bidder') {
        $errorMessage = 'Only eligible bidders may register interest.';
    } elseif (!AuctionWorkflow::positiveId($id)) {
        $errorMessage = 'Invalid auction.';
    } else {
        $workflow = new AuctionWorkflow($connection);
        if ($workflow->registerInterest($id, $user['id'], isset($_POST['request_reminder']) && $_POST['request_reminder'] === '1')) {
            header('Location: auction_detail.php?id=' . rawurlencode($id));
            exit;
        }
        $errorMessage = 'Interest can only be registered before an open auction starts.';
    }
} catch (PDOException $exception) {
    auction_database_error('auction interest', $exception);
}
header('HTTP/1.1 400 Bad Request');
require dirname(__FILE__) . '/views/layout/error.php';
