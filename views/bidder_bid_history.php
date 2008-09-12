<h3>Your bid history</h3>
<?php if (!count($bidHistory)) { ?>
<p>You have not placed any bids yet.</p>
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
