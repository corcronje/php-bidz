<h2>Bids and sales</h2>
<p><a href="admin_auctions.php">Manage auctions</a></p>
<?php
$hasAuction = $selectedAuction !== null && $selectedAuction !== '';
$filterParameters = array();
if ($hasAuction) { $filterParameters[] = 'auction_id=' . rawurlencode($selectedAuction); }
if ($selectedStatus !== '') { $filterParameters[] = 'status=' . rawurlencode($selectedStatus); }
if ($historyId !== '') { $filterParameters[] = 'history=' . rawurlencode($historyId); }
if ($historySearch !== '') { $filterParameters[] = 'history_search=' . rawurlencode($historySearch); }
$filterQuery = count($filterParameters) ? '?' . implode('&', $filterParameters) : '';
?>
<form action="admin_bids.php" method="get">
<?php if ($historyId !== '') { ?>
<input type="hidden" name="history" value="<?php echo auction_h($historyId); ?>" />
<?php } ?>
<?php if ($historyId !== '' || $historySearch !== '') { ?>
<input type="hidden" name="history_search" value="<?php echo auction_h($historySearch); ?>" />
<?php } ?>
<p><label for="auction_id">Auction</label>
<select name="auction_id" id="auction_id">
<option value="">All auctions</option>
<?php foreach ($auctions as $auction) { ?>
<option value="<?php echo auction_h($auction['id']); ?>"<?php if ((string)$auction['id'] === $selectedAuction) { ?> selected="selected"<?php } ?>><?php echo auction_h($auction['title']); ?> (#<?php echo auction_h($auction['id']); ?>)</option>
<?php } ?>
</select>
<label for="status">Item status</label>
<select name="status" id="status">
<option value="">All statuses</option>
<?php foreach (Bidding::itemStatuses() as $status) { ?>
<option value="<?php echo auction_h($status); ?>"<?php if ($status === $selectedStatus) { ?> selected="selected"<?php } ?>><?php echo auction_h(ucfirst($status)); ?></option>
<?php } ?>
</select> <input type="submit" value="Filter" /></p>
</form>
<?php if ($message !== '') { ?><p><?php echo auction_h($message); ?></p><?php } ?>
<?php if ($confirmation) {
    $confirmationItem = false;
    foreach ($confirmationItems as $entry) {
        if ((string)$entry['id'] === $confirmation['item_id'] && (string)$entry['bid_id'] === $confirmation['bid_id']) { $confirmationItem = $entry; break; }
    }
    if ($confirmationItem && Bidding::belowReserve($confirmationItem['reserve_cents'], $confirmationItem['amount_cents'])) { ?>
<h3>Confirm reserve waiver</h3>
<p>The highest bid for <?php echo auction_h($confirmationItem['item_title']); ?> is <?php echo auction_h(BidzMoney::formatZar($confirmationItem['amount_cents'])); ?>, below the reserve of <?php echo auction_h(BidzMoney::formatZar($confirmationItem['reserve_cents'])); ?>. Accepting it waives the reserve.</p>
<form action="admin_bids.php<?php echo auction_h($filterQuery); ?>" method="post">
<input type="hidden" name="csrf_token" value="<?php echo auction_h($csrfToken); ?>" />
<input type="hidden" name="action" value="confirm_waiver" />
<input type="hidden" name="item_id" value="<?php echo auction_h($confirmation['item_id']); ?>" />
<input type="hidden" name="bid_id" value="<?php echo auction_h($confirmation['bid_id']); ?>" />
<p><label><input type="checkbox" name="waiver" value="yes" /> I explicitly waive the reserve and accept this bid.</label></p>
<p><input type="submit" value="Confirm sale below reserve" /></p>
</form>
<?php } else { ?><p>The bid or reserve has changed. Review the current highest bid.</p><?php } } ?>
<h3>Highest bid per item</h3>
<?php if (!count($items)) { ?><?php if ($selectedStatus !== '') { ?><p>No items match the selected filters.</p><?php } else { ?><p>No items have been attached<?php if ($hasAuction) { ?> to this auction<?php } ?>.</p><?php } } ?>
<table><tr><th>Auction / lot / item</th><th>Status</th><th>Highest bid</th><th>Reserve</th><th>Action</th></tr>
<?php foreach ($items as $entry) { ?>
<tr><td><?php echo auction_h($entry['auction_title'] . ' / ' . $entry['lot_number'] . ' / ' . $entry['item_title']); ?></td>
<td><?php echo auction_h($entry['status']); ?><?php if ($entry['status'] === 'sold') { ?> (accepted <?php echo auction_h($entry['accepted_at']); ?> UTC<?php if ($entry['reserve_waived']) { ?>, reserve waived<?php } ?>)<?php } ?></td>
<td><?php echo $entry['bid_id'] === null ? 'No bids' : auction_h(BidzMoney::formatZar($entry['amount_cents'])) . ' (bidder #' . auction_h($entry['bidder_id']) . ': ' . auction_h($entry['first_name'] . ' ' . $entry['last_name']) . ')'; ?> <a href="admin_bids.php?history=<?php echo auction_h(rawurlencode($entry['id'])); ?><?php if ($hasAuction) { ?>&amp;auction_id=<?php echo auction_h(rawurlencode($selectedAuction)); ?><?php } ?><?php if ($selectedStatus !== '') { ?>&amp;status=<?php echo auction_h(rawurlencode($selectedStatus)); ?><?php } ?><?php if ($historySearch !== '') { ?>&amp;history_search=<?php echo auction_h(rawurlencode($historySearch)); ?><?php } ?>">History</a></td>
<td><?php echo $entry['reserve_cents'] === null ? 'None' : auction_h(BidzMoney::formatZar($entry['reserve_cents'])); ?><?php if ($entry['bid_id'] !== null && Bidding::belowReserve($entry['reserve_cents'], $entry['amount_cents'])) { ?> (below reserve)<?php } ?></td>
<td><a href="admin/item-edit.php?id=<?php echo auction_h($entry['equipment_item_id']); ?>">Inspect / edit equipment</a>
<?php if ($entry['status'] === 'pending') { ?>
<form action="admin_bids.php<?php echo auction_h($filterQuery); ?>" method="post"><input type="hidden" name="csrf_token" value="<?php echo auction_h($csrfToken); ?>" /><input type="hidden" name="action" value="open" /><input type="hidden" name="item_id" value="<?php echo auction_h($entry['id']); ?>" /><input type="submit" value="Open item" /></form>
<?php } elseif (($entry['status'] === 'active' || $entry['status'] === 'unsold') && $entry['bid_id'] !== null) { ?>
<form action="admin_bids.php<?php echo auction_h($filterQuery); ?>" method="post"><input type="hidden" name="csrf_token" value="<?php echo auction_h($csrfToken); ?>" /><input type="hidden" name="action" value="accept" /><input type="hidden" name="item_id" value="<?php echo auction_h($entry['id']); ?>" /><input type="hidden" name="bid_id" value="<?php echo auction_h($entry['bid_id']); ?>" /><input type="submit" value="Accept highest bid" /></form>
<?php } ?>
<?php if ($entry['auction_status'] === 'closed' && ($entry['status'] === 'pending' || $entry['status'] === 'active')) { ?>
<form action="admin_bids.php<?php echo auction_h($filterQuery); ?>" method="post"><input type="hidden" name="csrf_token" value="<?php echo auction_h($csrfToken); ?>" /><input type="hidden" name="action" value="mark_unsold" /><input type="hidden" name="item_id" value="<?php echo auction_h($entry['id']); ?>" /><input type="submit" value="Mark unsold" /></form>
<?php } ?>
<?php if ($entry['auction_status'] !== 'closed' && ($entry['status'] === 'pending' || $entry['status'] === 'active')) { ?>
<form action="admin_bids.php<?php echo auction_h($filterQuery); ?>" method="post"><input type="hidden" name="csrf_token" value="<?php echo auction_h($csrfToken); ?>" /><input type="hidden" name="action" value="withdraw" /><input type="hidden" name="item_id" value="<?php echo auction_h($entry['id']); ?>" /><input type="submit" value="Withdraw item" /></form>
<?php } ?></td></tr>
<?php } ?></table>
<?php if ($historyId !== '') { ?>
<h3>Bid history for item #<?php echo auction_h($historyId); ?></h3>
<form action="admin_bids.php" method="get">
<input type="hidden" name="history" value="<?php echo auction_h($historyId); ?>" />
<?php if ($hasAuction) { ?><input type="hidden" name="auction_id" value="<?php echo auction_h($selectedAuction); ?>" /><?php } ?>
<?php if ($selectedStatus !== '') { ?><input type="hidden" name="status" value="<?php echo auction_h($selectedStatus); ?>" /><?php } ?>
<p><label for="history_search">Bidder first name, last name or email</label>
<input type="text" name="history_search" id="history_search" value="<?php echo auction_h($historySearch); ?>" />
<input type="submit" value="Search history" />
<a href="admin_bids.php?history=<?php echo auction_h(rawurlencode($historyId)); ?><?php if ($hasAuction) { ?>&amp;auction_id=<?php echo auction_h(rawurlencode($selectedAuction)); ?><?php } ?><?php if ($selectedStatus !== '') { ?>&amp;status=<?php echo auction_h(rawurlencode($selectedStatus)); ?><?php } ?>">Clear search</a></p>
</form>
<?php if (!count($history)) { ?><p>No bids found.</p><?php } else { ?>
<table><tr><th>Bid</th><th>Bidder</th><th>Amount</th><th>Time (UTC)</th></tr>
<?php foreach ($history as $bid) { ?><tr><td><?php echo auction_h($bid['id']); ?></td><td><?php echo auction_h($bid['first_name'] . ' ' . $bid['last_name'] . ' (#' . $bid['bidder_id'] . ', ' . $bid['email'] . ')'); ?></td><td><?php echo auction_h(BidzMoney::formatZar($bid['amount_cents'])); ?></td><td><?php echo auction_h($bid['placed_at']); ?></td></tr><?php } ?>
</table><?php } } ?>
