<?php
require_once dirname(__FILE__) . '/includes/account_init.php';
require_once dirname(__FILE__) . '/includes/auction_init.php';
require_once dirname(__FILE__) . '/classes/AuctionReport.php';
try {
    Auth::requireAdmin();
    $report = new AuctionReport(Database::getConnection());
    $selectedAuction = array_key_exists('auction_id', $_GET) ? $_GET['auction_id'] : null;
    try {
        $report->selectAuction($selectedAuction);
    } catch (InvalidArgumentException $exception) {
        header('HTTP/1.1 400 Bad Request');
        $errorMessage = $exception->getMessage();
        require dirname(__FILE__) . '/views/layout/error.php';
        exit;
    }
    $auctions = $report->auctions();
    $summary = $report->summary();
    $auctionTotals = ($selectedAuction === null || $selectedAuction === '') ? $report->auctionTotals() : array();
    $topSales = $report->topSales();
    $highestBids = $report->highestBids();
    $bidHistory = $report->bidHistory();
} catch (PDOException $exception) {
    auction_database_error('auction reporting', $exception);
}
$pageTitle = 'Auction report';
require dirname(__FILE__) . '/views/layout/header.php';
require dirname(__FILE__) . '/views/auction_report/admin.php';
require dirname(__FILE__) . '/views/layout/footer.php';
