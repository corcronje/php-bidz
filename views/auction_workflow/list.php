<h2>Auctions</h2>
<form action="auctions.php" method="get">
    <label for="search">Search auction titles and descriptions</label>
    <input type="text" name="search" id="search" value="<?php echo auction_h($searchText); ?>" />
    <input type="submit" value="Search" />
</form>
<?php if (!count($auctions)) { ?><p>No auctions found.</p><?php } else { ?>
<table summary="Auctions and start times"><thead><tr><th>Auction</th><th>Description</th><th>Start</th><th>Availability</th></tr></thead><tbody>
<?php foreach ($auctions as $auction) { $availability = AuctionWorkflow::availability($auction['status'], $auction['starts_at'], $nowUtc); ?>
<tr><td><a href="auction_detail.php?id=<?php echo (int)$auction['id']; ?>"><?php echo auction_h($auction['title']); ?></a></td>
<td><?php echo nl2br(auction_h($auction['description'])); ?></td><td><?php echo auction_h(auction_display_start($auction['starts_at'])); ?></td>
<td><?php echo auction_h(ucfirst($availability)); ?><?php if ($availability == 'upcoming') { ?> - bidding not yet available<?php } ?></td></tr>
<?php } ?></tbody></table><?php } ?>
