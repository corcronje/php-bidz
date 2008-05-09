<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>Account</title></head>
<body>
<h1>Account</h1>
<p>Welcome, <?php echo account_escape($user['first_name'] . ' ' . $user['last_name']); ?>.</p>
<p><a href="change_password.php">Change password</a></p>
<?php if ($user['role'] === 'admin') { ?>
<h2>Administration</h2>
<ul>
<li><a href="admin_bidders.php">Manage bidders</a></li>
<li><a href="admin/items.php">Manage equipment</a></li>
<li><a href="admin_auctions.php">Manage auctions and lots</a></li>
<li><a href="admin_bids.php">Manage bids and sales</a></li>
<li><a href="admin_auction_report.php">Auction report</a></li>
</ul>
<?php } elseif ($user['role'] === 'bidder') {
    require dirname(__FILE__) . '/bidder_auctions.php';
    require dirname(__FILE__) . '/bidder_bid_history.php';
} ?>
<form action="logout.php" method="post">
<input type="hidden" name="csrf" value="<?php echo account_escape($csrf); ?>">
<button type="submit">Sign out</button>
</form>
</body>
</html>
