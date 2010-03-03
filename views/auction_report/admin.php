<h2>Auction report</h2>
<?php
$printScope = 'All auctions';
if ($selectedAuction !== null && $selectedAuction !== '') {
    $printScope = 'Auction #' . $selectedAuction;
    foreach ($auctions as $auction) {
        if ((string)$auction['id'] === $selectedAuction) {
            $printScope = $auction['title'] . ' (#' . $auction['id'] . ')';
            break;
        }
    }
}
?>
<p class="print-only">Auction scope: <?php echo auction_h($printScope); ?></p>
<p class="screen-only"><a href="admin_auctions.php">Manage auctions</a> | <a href="admin_bids.php">Bids and sales</a></p>
<form action="admin_auction_report.php" method="get">
<label for="auction_id">Auction</label>
<select name="auction_id" id="auction_id">
<option value="">All auctions</option>
<?php foreach ($auctions as $auction) { ?><option value="<?php echo auction_h($auction['id']); ?>"<?php if ((string)$auction['id'] === $selectedAuction) { ?> selected="selected"<?php } ?>><?php echo auction_h($auction['title'] . ' (#' . $auction['id'] . ')'); ?></option><?php } ?>
</select>
<input type="submit" value="Show report" />
</form>
<p>Listed items are auction items whose status is not withdrawn. Stock value is the sum of their reserves; an item with no reserve contributes zero. Sold items are listed items with sold status; sale values come from their accepted bids.</p>
<h3>Summary</h3>
<ul>
<li>Listed items: <?php echo auction_h($summary['listed_count']); ?></li>
<li>Stock value (reserves): <?php echo auction_h(AuctionReport::formatCents($summary['stock_cents'])); ?></li>
<li>Items sold: <?php echo auction_h($summary['sold_count']); ?></li>
<li>Total accepted sale value: <?php echo auction_h(AuctionReport::formatCents($summary['sale_cents'])); ?></li>
<li>Items marked unsold: <?php echo auction_h($summary['unsold_count']); ?></li>
<li>Unsold stock value (reserves): <?php echo auction_h(AuctionReport::formatCents($summary['unsold_stock_cents'])); ?></li>
<?php $valueRatio = AuctionReport::percentage($summary['sale_cents'], $summary['stock_cents']); ?>
<li>Sale-value-to-stock-value ratio (accepted sale value / stock value): <?php echo $valueRatio === null ? 'Undefined (stock value is zero)' : auction_h($valueRatio) . '%'; ?></li>
<?php $soldRatio = AuctionReport::percentage($summary['sold_count'], $summary['listed_count']); ?>
<li>Percentage of listed items sold (item count): <?php echo $soldRatio === null ? 'Undefined (no listed items)' : auction_h($soldRatio) . '%'; ?></li>
</ul>
<?php if ($summary['missing_accepted_count'] != '0') { ?><p>Warning: <?php echo auction_h($summary['missing_accepted_count']); ?> sold item(s) have no accepted bid and are excluded from sale value and top sales.</p><?php } ?>
<?php if ($selectedAuction === null || $selectedAuction === '') { ?>
<h3>Totals by auction</h3>
<?php if (!count($auctionTotals)) { ?><p>No auctions.</p><?php } else { ?>
<table><tr><th>Auction</th><th>Listed items</th><th>Stock value</th><th>Items sold</th><th>Accepted sale value</th><th>Items unsold</th><th>Unsold stock value</th></tr>
<?php foreach ($auctionTotals as $entry) { ?><tr><td><?php echo auction_h($entry['title'] . ' (#' . $entry['id'] . ')'); ?></td><td><?php echo auction_h($entry['listed_count']); ?></td><td><?php echo auction_h(AuctionReport::formatCents($entry['stock_cents'])); ?></td><td><?php echo auction_h($entry['sold_count']); ?></td><td><?php echo auction_h(AuctionReport::formatCents($entry['sale_cents'])); ?></td><td><?php echo auction_h($entry['unsold_count']); ?></td><td><?php echo auction_h(AuctionReport::formatCents($entry['unsold_stock_cents'])); ?></td></tr><?php } ?></table><?php } ?>
<?php } ?>
<h3>Ten highest-performing sold items</h3>
<p>Ranked by accepted sale amount descending; equal amounts are ordered by ascending auction item ID.</p>
<?php if (!count($topSales)) { ?><p>No accepted sales.</p><?php } else { ?>
<table><tr><th>Auction item ID</th><th>Auction / lot / item</th><th>Accepted sale value</th><th>Reserve</th><th>Reserve result</th></tr>
<?php foreach ($topSales as $entry) { ?><tr><td><?php echo auction_h($entry['id']); ?></td><td><?php echo auction_h($entry['auction_title'] . ' / ' . $entry['lot_number'] . ' / ' . $entry['item_title']); ?></td><td><?php echo auction_h(AuctionReport::formatCents($entry['amount_cents'])); ?></td><td><?php echo $entry['reserve_cents'] === null ? 'None' : auction_h(AuctionReport::formatCents($entry['reserve_cents'])); ?></td><td><?php echo auction_h($entry['reserve_result']); ?></td></tr><?php } ?></table><?php } ?>
<h3>Highest bid per item</h3>
<p>All item statuses are included. Equal highest bids are ordered by ascending bid ID; items without bids are shown.</p>
<?php if (!count($highestBids)) { ?><p>No auction items.</p><?php } else { ?>
<table><tr><th>Auction item ID</th><th>Auction / lot / item</th><th>Status</th><th>Highest bid</th><th>Reserve</th><th>Reserve result</th><th>Bidder ID</th><th>Time (UTC)</th></tr>
<?php foreach ($highestBids as $entry) { ?><tr><td><?php echo auction_h($entry['id']); ?></td><td><?php echo auction_h($entry['auction_title'] . ' / ' . $entry['lot_number'] . ' / ' . $entry['item_title']); ?></td><td><?php echo auction_h($entry['status']); ?></td><td><?php echo $entry['bid_id'] === null ? 'No bids' : auction_h(AuctionReport::formatCents($entry['amount_cents'])); ?></td><td><?php echo $entry['reserve_cents'] === null ? 'None' : auction_h(AuctionReport::formatCents($entry['reserve_cents'])); ?></td><td><?php echo auction_h($entry['reserve_result']); ?></td><td><?php echo $entry['bid_id'] === null ? '-' : auction_h($entry['bidder_id']); ?></td><td><?php echo $entry['bid_id'] === null ? '-' : auction_h($entry['placed_at']); ?></td></tr><?php } ?></table><?php } ?>
<h3>Detailed bid history</h3>
<p>All item statuses are included; times are UTC.</p>
<?php if (!count($bidHistory)) { ?><p>No bids have been placed.</p><?php } else { ?>
<table><tr><th>Bid ID</th><th>Auction item ID</th><th>Auction / lot / item</th><th>Status</th><th>Bidder</th><th>Amount</th><th>Time (UTC)</th></tr>
<?php foreach ($bidHistory as $bid) { ?><tr><td><?php echo auction_h($bid['bid_id']); ?></td><td><?php echo auction_h($bid['item_id']); ?></td><td><?php echo auction_h($bid['auction_title'] . ' / ' . $bid['lot_number'] . ' / ' . $bid['item_title']); ?></td><td><?php echo auction_h($bid['status']); ?></td><td><?php echo auction_h($bid['first_name'] . ' ' . $bid['last_name'] . ' (#' . $bid['bidder_id'] . ', ' . $bid['email'] . ')'); ?></td><td><?php echo auction_h(AuctionReport::formatCents($bid['amount_cents'])); ?></td><td><?php echo auction_h($bid['placed_at']); ?></td></tr><?php } ?></table><?php } ?>
