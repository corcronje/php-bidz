<p><a href="auctions.php">All auctions</a></p>
<h2><?php echo auction_h($auction['title']); ?></h2>
<p><?php echo nl2br(auction_h($auction['description'])); ?></p>
<p>Start: <?php echo auction_h(auction_display_start($auction['starts_at'])); ?></p>
<p>Availability: <?php echo auction_h(ucfirst($availability)); ?>. <?php if ($availability == 'upcoming') { ?>Bidding is not yet available.<?php } elseif ($availability == 'closed') { ?>Bidding is closed.<?php } ?></p>
<?php if ($availability == 'upcoming') { ?>
<?php if ($bidder) { ?>
<form action="auction_interest.php" method="post">
<input type="hidden" name="csrf_token" value="<?php echo auction_h($csrfToken); ?>" />
<input type="hidden" name="auction_id" value="<?php echo (int)$auction['id']; ?>" />
<p><input type="checkbox" name="request_reminder" id="request-reminder" value="1"<?php if ($interest && $interest['reminder_requested']) { ?> checked="checked"<?php } ?> /> <label for="request-reminder">Request an email reminder</label></p>
<input type="submit" value="<?php echo $interest ? 'Update interest' : 'Register interest'; ?>" />
</form>
<?php } elseif (!$user) { ?><p><a href="login.php">Sign in</a> as a bidder to register interest.</p><?php } else { ?><p>Only eligible bidders can register interest.</p><?php } ?>
<?php } ?>
<h3>Lots and equipment</h3>
<?php if (!count($lots)) { ?><p>No lots have been added.</p><?php } ?>
<?php foreach ($lots as $lot) { ?>
<h4>Lot <?php echo auction_h($lot['lot_number']); ?>: <?php echo auction_h($lot['title']); ?></h4>
<p><?php echo nl2br(auction_h($lot['description'])); ?></p>
<?php if (!count($lot['items'])) { ?><p>No equipment attached.</p><?php } ?>
<?php foreach ($lot['items'] as $item) { ?>
<div><strong><?php echo auction_h($item['title']); ?></strong><p><?php echo nl2br(auction_h($item['description'])); ?></p>
<p>Manufacturer: <?php echo auction_h($item['manufacturer']); ?>; Model: <?php echo auction_h($item['model']); ?>; Year: <?php echo auction_h($item['manufacture_year']); ?></p>
<p>Opening amount: <?php echo auction_h(BidzMoney::formatZar($item['minimum_opening_cents'])); ?>; Item status: <?php echo auction_h($item['status']); ?></p>
<?php $next = Bidding::nextMinimum($item['minimum_opening_cents'], $item['minimum_increment_cents'], $item['highest_cents']); ?>
<p>Current bid: <?php echo $item['highest_cents'] === null ? 'No bids' : auction_h(BidzMoney::formatZar($item['highest_cents'])); ?>;
Increment: <?php echo auction_h(BidzMoney::formatZar($item['minimum_increment_cents'])); ?>;
Next minimum: <?php echo $next === null ? 'No higher amount can be stored' : auction_h(BidzMoney::formatZar($next)); ?>.</p>
<?php if ($availability == 'active' && $item['status'] == 'active' && $next !== null) { ?>
<?php if ($bidder) { ?>
<form action="bid.php" method="post">
<input type="hidden" name="csrf_token" value="<?php echo auction_h($csrfToken); ?>" />
<input type="hidden" name="item_id" value="<?php echo auction_h($item['id']); ?>" />
<p><label>Bid in rand <input type="text" name="amount_zar" /></label> <input type="submit" value="Place bid" /></p>
</form>
<?php } elseif (!$user) { ?><p><a href="login.php">Sign in</a> as a bidder to bid.</p><?php } ?>
<?php } ?>
<?php if ($availability != 'closed') { foreach ($item['images'] as $image) { ?><img src="image.php?id=<?php echo (int)$image['id']; ?>" alt="<?php echo auction_h($item['title']); ?>" width="120" /><?php } } ?>
</div><?php } } ?>
