<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>Bidder management</title></head>
<body>
<h1>Bidder management</h1>
<p><a href="account.php">Account</a></p>
<form action="admin_bidders.php" method="get">
<label for="search">Search name, email, company or phone</label>
<input type="text" id="search" name="search" value="<?php echo account_escape($search); ?>">
<label for="blocked">Status</label>
<select id="blocked" name="blocked">
<option value=""<?php if ($blocked === '') { ?> selected="selected"<?php } ?>>All bidders</option>
<option value="0"<?php if ($blocked === '0') { ?> selected="selected"<?php } ?>>Active</option>
<option value="1"<?php if ($blocked === '1') { ?> selected="selected"<?php } ?>>Blocked</option>
</select>
<button type="submit">Search</button>
<?php if ($search !== '') { ?><a href="admin_bidders.php<?php if ($blocked !== '') { ?>?blocked=<?php echo account_escape($blocked); ?><?php } ?>">Clear search</a><?php } ?>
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
<section>
<h2><?php echo account_escape($bidder['first_name'] . ' ' . $bidder['last_name']); ?></h2>
<p>Email: <?php echo account_escape($bidder['email']); ?><br>
Company: <?php echo account_escape((string) $bidder['company']); ?><br>
Phone: <?php echo account_escape((string) $bidder['phone']); ?><br>
Address: <?php echo account_escape((string) $bidder['address_line1']); ?><br>
<?php echo account_escape((string) $bidder['address_line2']); ?><br>
<?php echo account_escape((string) $bidder['city']); ?>, <?php echo account_escape((string) $bidder['region']); ?> <?php echo account_escape((string) $bidder['postal_code']); ?><br>
<?php echo account_escape((string) $bidder['country']); ?></p>
<p>Status: <?php echo $bidder['is_blocked'] ? 'Blocked' : 'Active'; ?></p>
<p><a href="admin_bidder_edit.php?id=<?php echo account_escape($bidder['id']); ?>">Edit</a></p>
<form action="admin_bidder_status.php" method="post">
<input type="hidden" name="csrf" value="<?php echo account_escape($csrf); ?>">
<input type="hidden" name="id" value="<?php echo account_escape($bidder['id']); ?>">
<input type="hidden" name="blocked" value="<?php echo $bidder['is_blocked'] ? '0' : '1'; ?>">
<button type="submit"><?php echo $bidder['is_blocked'] ? 'Reinstate' : 'Block'; ?></button>
</form>
</section>
<?php } ?>
</body>
</html>
