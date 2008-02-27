<?php
require_once dirname(__FILE__) . '/includes/account_init.php';
require_once dirname(__FILE__) . '/includes/auction_init.php';
require_once dirname(__FILE__) . '/classes/AuctionReport.php';
try {
    Auth::requireAdmin();
    $report = new AuctionReport(Database::getConnection());
    $summary = $report->summary();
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
