<h3>Active and upcoming auctions</h3>
<form action="account.php" method="get">
<input type="hidden" name="bid_history_search" value="<?php echo auction_h($bidHistorySearch); ?>" />
<label for="search">Search auction titles and descriptions</label>
<input type="text" name="search" id="search" maxlength="190" value="<?php echo auction_h($searchText); ?>" />
<button type="submit">Search</button>
<a href="account.php<?php echo $bidHistorySearch !== '' ? '?bid_history_search=' . rawurlencode($bidHistorySearch) : ''; ?>">Clear search</a>
</form>
<?php if (!count($auctions)) { ?>
<?php if ($searchText !== '') { ?><p>No active or upcoming auctions match &quot;<?php echo auction_h($searchText); ?>&quot;. Try another search or clear the search to see all active and upcoming auctions.</p>
<?php } else { ?><p>No active or upcoming auctions.</p><?php } ?>
<?php } else { ?>
<table summary="Active and upcoming auctions and start times">
<thead><tr><th>Auction</th><th>Start</th><th>Availability</th><th>Interest and reminder</th></tr></thead><tbody>
<?php foreach ($auctions as $auction) { $availability = AuctionWorkflow::availability($auction['status'], $auction['starts_at'], $nowUtc); ?>
<tr><td><a href="auction_detail.php?id=<?php echo auction_h($auction['id']); ?>"><?php echo auction_h($auction['title']); ?></a></td>
<td><?php echo auction_h(auction_display_start($auction['starts_at'])); ?></td>
<td><?php echo auction_h(ucfirst($availability)); ?><?php if ($availability == 'upcoming') { ?> - bidding not yet available<?php } ?></td>
<td><?php if ($auction['interest_auction_id'] === null) { ?>Not registered<?php if ($availability == 'upcoming') { ?> - <a href="auction_detail.php?id=<?php echo auction_h($auction['id']); ?>">Register interest or request a reminder</a><?php } ?>
<?php } else { ?>Interest registered; reminder <?php echo $auction['reminder_requested'] ? 'requested' : 'not requested'; ?><?php if ($availability == 'upcoming') { ?> - <a href="auction_detail.php?id=<?php echo auction_h($auction['id']); ?>">Update preferences</a><?php } ?><?php } ?></td></tr>
<?php } ?></tbody></table><?php } ?>
