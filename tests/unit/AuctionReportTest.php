<?php
require_once dirname(__FILE__) . '/../../classes/AuctionReport.php';
require_once dirname(__FILE__) . '/../../includes/auction_init.php';

class AuctionReportTestDatabase
{
    var $sql = '';
    var $parameters = array();
    function prepare($sql) { $this->sql = $sql; return $this; }
    function execute($values) { $this->parameters = $values; }
    function fetch($mode)
    {
        if ($this->sql === 'SELECT id FROM auctions WHERE id = ?') {
            return $this->parameters === array('2') ? array('id' => '2') : false;
        }
        return array();
    }
    function fetchAll($mode) { return array(); }
}

class AuctionReportTest extends PHPUnit_Framework_TestCase
{
    function testPercentagesHandleZeroAndExactRoundingWithoutFloats()
    {
        $this->assertNull(AuctionReport::percentage('100', '0'));
        $this->assertEquals('0.00', AuctionReport::percentage('0', '7'));
        $this->assertEquals('33.33', AuctionReport::percentage('1', '3'));
        $this->assertEquals('0.01', AuctionReport::percentage('1', '20000'));
        $this->assertEquals('200.00', AuctionReport::percentage('36893488147419103230', '18446744073709551615'));
        $this->assertEquals('R 368,934,881,474,191,032.30', AuctionReport::formatCents('36893488147419103230'));
    }

    function testSummaryAndTopSalesUseAcceptedBidsAndListedStatus()
    {
        $db = new AuctionReportTestDatabase();
        $report = new AuctionReport($db);
        $report->summary();
        $this->assertTrue(strpos($db->sql, "ai.status <> 'withdrawn'") !== false);
        $this->assertTrue(strpos($db->sql, 'b.id = ai.accepted_bid_id AND b.auction_item_id = ai.id') !== false);
        $this->assertTrue(strpos($db->sql, 'SUM(ai.reserve_cents)') !== false);
        $this->assertTrue(strpos($db->sql, "ai.status = 'unsold'") !== false);
        $this->assertTrue(strpos($db->sql, 'AS unsold_stock_cents') !== false);
        $report->topSales();
        $this->assertTrue(strpos($db->sql, "WHERE ai.status = 'sold'") !== false);
        $this->assertTrue(strpos($db->sql, 'b.id = ai.accepted_bid_id AND b.auction_item_id = ai.id') !== false);
        $this->assertTrue(strpos($db->sql, 'ORDER BY b.amount_cents DESC, ai.id ASC LIMIT 10') !== false);
        $this->assertTrue(strpos($db->sql, 'ai.reserve_cents') !== false);
        $this->assertTrue(strpos($db->sql, "'Below reserve'") !== false);
    }

    function testAuctionTotalsIncludeEmptyAuctionsAndExcludeWithdrawnItems()
    {
        $db = new AuctionReportTestDatabase();
        $report = new AuctionReport($db);
        $report->auctionTotals();
        $this->assertTrue(strpos($db->sql, 'FROM auctions a LEFT JOIN auction_items ai') !== false);
        $this->assertTrue(strpos($db->sql, 'COUNT(ai.id) AS listed_count') !== false);
        $this->assertTrue(strpos($db->sql, "ai.status <> 'withdrawn'") !== false);
        $this->assertTrue(strpos($db->sql, "ai.status = 'unsold'") !== false);
        $this->assertTrue(strpos($db->sql, 'GROUP BY a.id, a.title') !== false);
        $this->assertTrue(strpos($db->sql, 'ORDER BY a.starts_at DESC, a.id DESC') !== false);
    }

    function testHistoricalQueriesIncludeWithdrawnAndBidlessItems()
    {
        $db = new AuctionReportTestDatabase();
        $report = new AuctionReport($db);
        $report->highestBids();
        $this->assertTrue(strpos($db->sql, 'LEFT JOIN bids b') !== false);
        $this->assertTrue(strpos($db->sql, 'ORDER BY b2.amount_cents DESC, b2.id ASC LIMIT 1') !== false);
        $this->assertTrue(strpos($db->sql, 'ai.reserve_cents') !== false);
        $this->assertTrue(strpos($db->sql, "'Below reserve'") !== false);
        $this->assertTrue(strpos($db->sql, "status <> 'withdrawn'") === false);
        $report->bidHistory();
        $this->assertTrue(strpos($db->sql, 'FROM bids b JOIN auction_items ai') !== false);
        $this->assertTrue(strpos($db->sql, "status <> 'withdrawn'") === false);
    }

    function testAuctionScopeAppliesToEverySectionAndCanBeReset()
    {
        $db = new AuctionReportTestDatabase();
        $report = new AuctionReport($db);
        $methods = array('summary', 'topSales', 'highestBids', 'bidHistory');
        foreach ($methods as $method) {
            $report->$method();
            $this->assertTrue(strpos($db->sql, 'ai.auction_id = ?') === false);
            $this->assertEquals(array(), $db->parameters);
        }
        $report->selectAuction('2');
        foreach ($methods as $method) {
            $report->$method();
            $this->assertTrue(strpos($db->sql, 'ai.auction_id = ?') !== false);
            $this->assertEquals(array('2'), $db->parameters);
        }
        $report->topSales();
        $this->assertTrue(strpos($db->sql, 'ai.auction_id = ? ORDER BY') !== false);
        $report->selectAuction('');
        foreach ($methods as $method) {
            $report->$method();
            $this->assertTrue(strpos($db->sql, 'ai.auction_id = ?') === false);
            $this->assertEquals(array(), $db->parameters);
        }
    }

    function testInvalidOrUnknownAuctionSelectionsAreRejected()
    {
        $db = new AuctionReportTestDatabase();
        $report = new AuctionReport($db);
        $invalid = array(array('2'), '0', '01', '-1', '2 OR 1=1', '4294967296', '3');
        foreach ($invalid as $id) {
            $rejected = false;
            try {
                $report->selectAuction($id);
            } catch (InvalidArgumentException $exception) {
                $rejected = true;
            }
            $this->assertTrue($rejected);
        }
    }

    function renderScopeReport($selectedAuction, $auctions, $summary = null, $topSales = null, $auctionTotals = null)
    {
        if ($summary === null) {
            $summary = array('listed_count' => '0', 'stock_cents' => '0', 'sold_count' => '0', 'sale_cents' => '0', 'unsold_count' => '0', 'unsold_stock_cents' => '0', 'missing_accepted_count' => '0');
        }
        if ($topSales === null) { $topSales = array(); }
        if ($auctionTotals === null) { $auctionTotals = array(); }
        $highestBids = array();
        $bidHistory = array();
        ob_start();
        require dirname(__FILE__) . '/../../views/auction_report/admin.php';
        return ob_get_clean();
    }

    function testPrintScopeShowsAllAuctionsForDefaultAndReset()
    {
        $auctions = array(array('id' => '2', 'title' => 'Selected'));
        foreach (array(null, '') as $selectedAuction) {
            $html = $this->renderScopeReport($selectedAuction, $auctions);
            $this->assertTrue(strpos($html, '<p class="print-only">Auction scope: All auctions</p>') !== false);
        }
    }

    function testPrintScopeEscapesSelectedAuctionTitle()
    {
        $auctions = array(array('id' => '3', 'title' => 'Other'), array('id' => '2', 'title' => '<Tools & "Parts">'));
        $html = $this->renderScopeReport('2', $auctions);
        $this->assertTrue(strpos($html, '<p class="print-only">Auction scope: &lt;Tools &amp; &quot;Parts&quot;&gt; (#2)</p>') !== false);
        $this->assertTrue(strpos($html, '<option value="2" selected="selected">&lt;Tools &amp; &quot;Parts&quot;&gt; (#2)</option>') !== false);
        $this->assertTrue(strpos($html, '<Tools & "Parts">') === false);
    }

    function testPrintScopeFallsBackToSelectedIdWhenAuctionIsMissing()
    {
        $html = $this->renderScopeReport('2', array());
        $this->assertTrue(strpos($html, '<p class="print-only">Auction scope: Auction #2</p>') !== false);
    }

    function testReportDisplaysUnsoldCountAndReserveValue()
    {
        $summary = array('listed_count' => '2', 'stock_cents' => '25000', 'sold_count' => '1', 'sale_cents' => '20000', 'unsold_count' => '1', 'unsold_stock_cents' => '12500', 'missing_accepted_count' => '0');
        $html = $this->renderScopeReport(null, array(), $summary);
        $this->assertTrue(strpos($html, 'Items marked unsold: 1') !== false);
        $this->assertTrue(strpos($html, 'Unsold stock value (reserves): R 125.00') !== false);
    }

    function testTopSalesShowPrivateReserveOutcome()
    {
        $sales = array(
            array('id' => '1', 'auction_title' => 'Auction', 'lot_number' => '1', 'item_title' => 'Loader', 'amount_cents' => '10000', 'reserve_cents' => '12500', 'reserve_result' => 'Below reserve'),
            array('id' => '2', 'auction_title' => 'Auction', 'lot_number' => '2', 'item_title' => 'Tractor', 'amount_cents' => '20000', 'reserve_cents' => '15000', 'reserve_result' => 'Reserve met'),
            array('id' => '3', 'auction_title' => 'Auction', 'lot_number' => '3', 'item_title' => 'Grader', 'amount_cents' => '5000', 'reserve_cents' => null, 'reserve_result' => 'No reserve')
        );
        $html = $this->renderScopeReport(null, array(), null, $sales);
        $this->assertTrue(strpos($html, 'Below reserve') !== false);
        $this->assertTrue(strpos($html, 'Reserve met') !== false);
        $this->assertTrue(strpos($html, 'No reserve') !== false);
        $this->assertTrue(strpos($html, '<td>None</td>') !== false);
        $this->assertTrue(strpos($html, 'R 125.00') !== false);
    }

    function testAuctionTotalsAppearOnlyForAllAuctionsAndEscapeTitles()
    {
        $totals = array(array('id' => '4', 'title' => '<Farm & Plant>', 'listed_count' => '0', 'stock_cents' => '0', 'sold_count' => '0', 'sale_cents' => '0', 'unsold_count' => '0', 'unsold_stock_cents' => '0'));
        $allAuctions = $this->renderScopeReport(null, array(), null, null, $totals);
        $this->assertTrue(strpos($allAuctions, 'Totals by auction') !== false);
        $this->assertTrue(strpos($allAuctions, '&lt;Farm &amp; Plant&gt; (#4)') !== false);
        $this->assertTrue(strpos($allAuctions, 'R 0.00') !== false);
        $selectedAuction = $this->renderScopeReport('4', array(), null, null, $totals);
        $this->assertTrue(strpos($selectedAuction, 'Totals by auction') === false);
    }

    function testReportEscapesPrivateHistoryAndLabelsUndefinedRatio()
    {
        $auctions = array(array('id' => '2', 'title' => '<Selected>'), array('id' => '3', 'title' => 'Other'));
        $selectedAuction = '2';
        $summary = array('listed_count' => '1', 'stock_cents' => '0', 'sold_count' => '0', 'sale_cents' => '0', 'unsold_count' => '0', 'unsold_stock_cents' => '0', 'missing_accepted_count' => '0');
        $topSales = array();
        $highestBids = array(
            array('id' => '1', 'auction_title' => '<script>', 'lot_number' => '1', 'item_title' => 'Item', 'status' => 'withdrawn', 'bid_id' => null, 'reserve_cents' => null, 'reserve_result' => 'No bids'),
            array('id' => '2', 'auction_title' => 'Other', 'lot_number' => '2', 'item_title' => 'Tractor', 'status' => 'unsold', 'bid_id' => '9', 'amount_cents' => '10000', 'reserve_cents' => '12500', 'reserve_result' => 'Below reserve', 'bidder_id' => '4', 'placed_at' => '2010-03-01 10:00:00')
        );
        $bidHistory = array(array('bid_id' => '2', 'item_id' => '1', 'auction_title' => '<script>', 'lot_number' => '1', 'item_title' => 'Item', 'status' => 'withdrawn', 'first_name' => '<Alice>', 'last_name' => 'Smith', 'bidder_id' => '3', 'email' => 'a@example.com', 'amount_cents' => '100', 'placed_at' => '2008-01-01 00:00:00'));
        $auctionTotals = array();
        ob_start();
        require dirname(__FILE__) . '/../../views/auction_report/admin.php';
        $html = ob_get_clean();
        $this->assertTrue(strpos($html, 'Undefined (stock value is zero)') !== false);
        $this->assertTrue(strpos($html, 'No bids') !== false);
        $this->assertTrue(strpos($html, 'Below reserve') !== false);
        $this->assertTrue(strpos($html, '&lt;script&gt;') !== false);
        $this->assertTrue(strpos($html, '&lt;Alice&gt;') !== false);
        $this->assertTrue(strpos($html, '<script>') === false);
        $this->assertTrue(strpos($html, '<p class="screen-only">') !== false);
        $this->assertTrue(strpos($html, '<option value="2" selected="selected">&lt;Selected&gt; (#2)</option>') !== false);
        $this->assertTrue(strpos($html, '<option value="">All auctions</option>') !== false);
    }
}
