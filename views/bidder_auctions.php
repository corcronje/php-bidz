<h2>Active and upcoming auctions</h2>
<?php if (!count($auctions)) { ?><p>No active or upcoming auctions.</p><?php } else { ?>
<table summary="Active and upcoming auctions and start times">
<thead><tr><th>Auction</th><th>Start</th><th>Availability</th><th>Interest and reminder</th></tr></thead><tbody>
<?php foreach ($auctions as $auction) { $availability = AuctionWorkflow::availability($auction['status'], $auction['starts_at'], $nowUtc); ?>
<tr><td><a href="auction_detail.php?id=<?php echo auction_h($auction['id']); ?>"><?php echo auction_h($auction['title']); ?></a></td>
<td><?php echo auction_h(auction_display_start($auction['starts_at'])); ?></td>
<td><?php echo auction_h(ucfirst($availability)); ?><?php if ($availability == 'upcoming') { ?> - bidding not yet available<?php } ?></td>
<td><?php if ($auction['interest_auction_id'] === null) { ?>Not registered<?php if ($availability == 'upcoming') { ?> - <a href="auction_detail.php?id=<?php echo auction_h($auction['id']); ?>">Register interest or request a reminder</a><?php } ?>
<?php } else { ?>Interest registered; reminder <?php echo $auction['reminder_requested'] ? 'requested' : 'not requested'; ?><?php if ($availability == 'upcoming') { ?> - <a href="auction_detail.php?id=<?php echo auction_h($auction['id']); ?>">Update preferences</a><?php } ?><?php } ?></td></tr>
<?php } ?></tbody></table><?php } ?>
