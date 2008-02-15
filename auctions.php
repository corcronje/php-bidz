<?php
require_once dirname(__FILE__) . '/includes/auction_init.php';
try {
    $workflow = new AuctionWorkflow(Database::getConnection());
    $searchText = auction_input($_GET, 'search');
    $auctions = $workflow->auctions($searchText);
} catch (PDOException $exception) {
    auction_database_error('auction list', $exception);
}
$nowUtc = gmdate('Y-m-d H:i:s');
$pageTitle = 'Auctions';
require dirname(__FILE__) . '/views/layout/header.php';
require dirname(__FILE__) . '/views/auction_workflow/list.php';
require dirname(__FILE__) . '/views/layout/footer.php';
