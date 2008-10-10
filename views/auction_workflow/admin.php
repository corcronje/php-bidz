<h2>Manage auctions</h2>
<p><a href="auctions.php">Public auctions</a> | <a href="admin_auctions.php?<?php echo auction_h($filterQuery); ?>">Create auction</a> | <a href="admin_bids.php">Bids and sales</a> | <a href="admin_auction_report.php">Auction report</a></p>
<form action="admin_auctions.php" method="get">
<?php if ($auction) { ?><input type="hidden" name="id" value="<?php echo (int)$id; ?>" /><?php } ?>
<label for="search">Search auction titles and descriptions</label>
<input type="text" name="search" id="search" value="<?php echo auction_h($searchText); ?>" />
<label for="filter_status">Saved status</label>
<select name="status" id="filter_status">
<option value="">All statuses</option>
<?php foreach (array('scheduled', 'active', 'closed') as $status) { ?><option value="<?php echo $status; ?>"<?php if ($statusFilter === $status) { ?> selected="selected"<?php } ?>><?php echo ucfirst($status); ?></option><?php } ?>
</select>
<label for="equipment_search">Search equipment title, manufacturer, model or year</label>
<input type="text" name="equipment_search" id="equipment_search" value="<?php echo auction_h($equipmentSearch); ?>" />
<input type="submit" value="Search" />
<a href="admin_auctions.php<?php if ($auction) { ?>?id=<?php echo rawurlencode($id); ?><?php } ?>">Clear filters</a>
</form>
<?php if (!count($auctions)) { ?>
<p><?php echo $searchText !== '' || $statusFilter !== '' ? 'No auctions match your filters.' : 'No auctions found.'; ?></p>
<?php } else { ?>
<ul><?php foreach ($auctions as $entry) { ?><li><a href="admin_auctions.php?id=<?php echo (int)$entry['id']; ?>&amp;<?php echo auction_h($filterQuery); ?>"><?php echo auction_h($entry['title']); ?></a> - Saved status: <?php echo auction_h($entry['status']); ?>; Start: <?php echo auction_h(auction_display_start($entry['starts_at'])); ?>; Registered interests: <?php echo (int)$entry['interest_count']; ?>; Reminder requests: <?php echo (int)$entry['reminder_count']; ?></li><?php } ?></ul>
<?php } ?>
<h3><?php echo $auction ? 'Edit auction' : 'Create auction'; ?></h3>
<form action="admin_auctions.php?<?php echo auction_h($filterQuery); ?>" method="post">
<input type="hidden" name="csrf_token" value="<?php echo auction_h($csrfToken); ?>" />
<input type="hidden" name="action" value="save" />
<?php if ($auction) { ?><input type="hidden" name="id" value="<?php echo (int)$auction['id']; ?>" /><?php } ?>
<p><label for="title">Title</label> <input type="text" name="title" id="title" value="<?php echo auction_h($values['title']); ?>" /></p>
<p><label for="description">Description</label> <textarea name="description" id="description"><?php echo auction_h($values['description']); ?></textarea></p>
<p><label for="starts_at">Start (YYYY-MM-DD HH:MM[:SS], <?php echo auction_h(auction_timezone()); ?>)</label> <input type="text" name="starts_at" id="starts_at" value="<?php echo auction_h($values['starts_at']); ?>" /></p>
<p><label for="status">Status</label> <select name="status" id="status"><?php foreach (array('scheduled', 'active', 'closed') as $status) { ?><option value="<?php echo $status; ?>"<?php if ($values['status'] == $status) { ?> selected="selected"<?php } ?>><?php echo ucfirst($status); ?></option><?php } ?></select></p>
<p><input type="submit" value="Save auction" /></p></form>
<?php if ($auction) { ?>
<h3>Create lot</h3>
<form action="admin_auctions.php?<?php echo auction_h($filterQuery); ?>" method="post">
<input type="hidden" name="csrf_token" value="<?php echo auction_h($csrfToken); ?>" /><input type="hidden" name="id" value="<?php echo (int)$id; ?>" /><input type="hidden" name="action" value="lot" />
<p><label for="lot_number">Lot number</label> <input type="text" id="lot_number" name="lot_number" /></p>
<p><label for="lot_title">Title</label> <input type="text" id="lot_title" name="lot_title" /></p>
<p><label for="lot_description">Description</label> <textarea id="lot_description" name="lot_description"></textarea></p>
<p><input type="submit" value="Create lot" /></p></form>
<h3>Attach equipment</h3>
<?php if (!count($lots)) { ?><p>Create a lot before attaching equipment.</p><?php } ?>
<?php if (!count($equipment)) { ?><p><?php echo $equipmentSearch !== '' ? 'No equipment matches your search. Clear or change the equipment search to see other items.' : 'Create an equipment item before attaching equipment.'; ?></p><?php } ?>
<?php if (count($lots) && count($equipment)) { ?>
<form action="admin_auctions.php?<?php echo auction_h($filterQuery); ?>" method="post">
<input type="hidden" name="csrf_token" value="<?php echo auction_h($csrfToken); ?>" /><input type="hidden" name="id" value="<?php echo (int)$id; ?>" /><input type="hidden" name="action" value="attach" />
<p><label for="lot_id">Lot</label> <select id="lot_id" name="lot_id"><?php foreach ($lots as $lot) { ?><option value="<?php echo (int)$lot['id']; ?>"><?php echo auction_h($lot['lot_number'] . ': ' . $lot['title']); ?></option><?php } ?></select></p>
<p><label for="equipment_id">Equipment</label> <select id="equipment_id" name="equipment_id"><?php foreach ($equipment as $item) { ?><option value="<?php echo (int)$item['id']; ?>"><?php echo auction_h($item['title']); ?> (#<?php echo (int)$item['id']; ?>)<?php if (isset($item['manufacturer']) && $item['manufacturer'] !== '') { ?>; Manufacturer: <?php echo auction_h($item['manufacturer']); ?><?php } ?><?php if (isset($item['model']) && $item['model'] !== '') { ?>; Model: <?php echo auction_h($item['model']); ?><?php } ?><?php if (isset($item['manufacture_year']) && $item['manufacture_year'] !== '') { ?>; Year: <?php echo auction_h($item['manufacture_year']); ?><?php } ?></option><?php } ?></select></p>
<p><label for="reserve_zar">Reserve in rand (optional, e.g. 1250.00)</label> <input type="text" id="reserve_zar" name="reserve_zar" value="<?php echo auction_h(auction_input($_POST, 'reserve_zar')); ?>" /></p>
<p><label for="minimum_opening_zar">Minimum opening in rand (e.g. 100.00)</label> <input type="text" id="minimum_opening_zar" name="minimum_opening_zar" value="<?php echo auction_h(auction_input($_POST, 'minimum_opening_zar')); ?>" /></p>
<p><label for="increment_zar">Required bid increment in rand (e.g. 1.00)</label> <input type="text" id="increment_zar" name="increment_zar" value="<?php echo auction_h(auction_input($_POST, 'increment_zar')); ?>" /></p>
<p><input type="submit" value="Attach equipment" /></p></form><?php } ?>
<h3>Current lots</h3>
<?php foreach ($lots as $lot) { ?><p>Lot <?php echo auction_h($lot['lot_number']); ?>: <?php echo auction_h($lot['title']); ?></p><ul><?php foreach ($lot['items'] as $item) { ?><li><?php echo auction_h($item['title']); ?> (<?php echo auction_h($item['status']); ?>) - Opening amount: <?php echo auction_h(BidzMoney::formatZar($item['minimum_opening_cents'])); ?>; Increment: <?php echo auction_h(BidzMoney::formatZar($item['minimum_increment_cents'])); ?>; Reserve: <?php echo $item['reserve_cents'] === null ? 'None' : auction_h(BidzMoney::formatZar($item['reserve_cents'])); ?></li><?php } ?></ul><?php } ?>
<?php } ?>
