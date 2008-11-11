<h2>Manage bidders</h2>
<form action="admin_bidders.php" method="get">
<p><label for="search">Search name, email, company or phone</label>
<input type="text" id="search" name="search" value="<?php echo account_escape($search); ?>" />
<label for="blocked">Status</label>
<select id="blocked" name="blocked">
<option value=""<?php if ($blocked === '') { ?> selected="selected"<?php } ?>>All bidders</option>
<option value="0"<?php if ($blocked === '0') { ?> selected="selected"<?php } ?>>Active</option>
<option value="1"<?php if ($blocked === '1') { ?> selected="selected"<?php } ?>>Blocked</option>
</select>
<input type="submit" value="Search" />
<?php if ($search !== '') { ?><a href="admin_bidders.php<?php if ($blocked !== '') { ?>?blocked=<?php echo account_escape($blocked); ?><?php } ?>">Clear search</a><?php } ?></p>
</form>
<?php if (!count($bidders)) { ?>
<p><?php
if ($search !== '' && $blocked !== '') {
    echo 'No bidders match your search and status filter.';
} elseif ($search !== '') {
    echo 'No bidders match your search. Clear the search to see all bidders.';
} elseif ($blocked !== '') {
    echo 'No bidders match your status filter.';
} else {
    echo 'No bidders found.';
}
?></p>
<?php } ?>
<?php foreach ($bidders as $bidder) { ?>
<div class="bidder">
<h3><?php echo account_escape($bidder['first_name'] . ' ' . $bidder['last_name']); ?></h3>
<dl>
<dt>Email</dt><dd><?php echo account_escape($bidder['email']); ?></dd>
<dt>Company</dt><dd><?php echo account_escape((string) $bidder['company']); ?></dd>
<dt>Phone</dt><dd><?php echo account_escape((string) $bidder['phone']); ?></dd>
<dt>Address</dt><dd><?php echo account_escape((string) $bidder['address_line1']); ?><br />
<?php echo account_escape((string) $bidder['address_line2']); ?><br />
<?php echo account_escape((string) $bidder['city']); ?>, <?php echo account_escape((string) $bidder['region']); ?> <?php echo account_escape((string) $bidder['postal_code']); ?><br />
<?php echo account_escape((string) $bidder['country']); ?></dd>
</dl>
<p>Status: <?php echo $bidder['is_blocked'] ? 'Blocked' : 'Active'; ?></p>
<p><a href="admin_bidder_edit.php?id=<?php echo account_escape($bidder['id']); ?>">Edit</a></p>
<form action="admin_bidder_status.php" method="post">
<input type="hidden" name="csrf" value="<?php echo account_escape($csrf); ?>" />
<input type="hidden" name="id" value="<?php echo account_escape($bidder['id']); ?>" />
<input type="hidden" name="blocked" value="<?php echo $bidder['is_blocked'] ? '0' : '1'; ?>" />
<input type="submit" value="<?php echo $bidder['is_blocked'] ? 'Reinstate' : 'Block'; ?>" />
</form>
</div>
<?php } ?>
