<h3>Your bid history</h3>
<form action="account.php" method="get">
<input type="hidden" name="search" value="<?php echo auction_h($searchText); ?>" />
<label for="bid_history_search">Search auction, lot number or title, and equipment title</label>
<input type="text" name="bid_history_search" id="bid_history_search" maxlength="190" value="<?php echo auction_h($bidHistorySearch); ?>" />
<button type="submit">Search</button>
<a href="account.php<?php echo $searchText !== '' ? '?search=' . rawurlencode($searchText) : ''; ?>">Clear search</a>
</form>
<?php if (!count($bidHistory)) { ?>
<?php if ($bidHistorySearch !== '') { ?><p>No bids match &quot;<?php echo auction_h($bidHistorySearch); ?>&quot;.</p>
<?php } else { ?>
<p>You have not placed any bids yet.</p>
<?php } ?>
<?php } else { ?>
<table summary="Your bids, newest first">
<thead><tr><th>Auction</th><th>Lot</th><th>Item</th><th>Your bid (ZAR)</th><th>Bid time (UTC)</th></tr></thead>
<tbody>
<?php foreach ($bidHistory as $bid) { ?>
<tr>
<td><a href="auction_detail.php?id=<?php echo auction_h($bid['auction_id']); ?>"><?php echo auction_h($bid['auction_title']); ?></a></td>
<td><?php echo auction_h($bid['lot_number']); ?> - <?php echo auction_h($bid['lot_title']); ?></td>
<td><?php echo auction_h($bid['item_title']); ?></td>
<td><?php echo auction_h(BidzMoney::formatZar($bid['amount_cents'])); ?></td>
<td><?php echo auction_h($bid['placed_at']); ?> UTC</td>
</tr>
<?php } ?>
</tbody>
</table>
<?php } ?>
