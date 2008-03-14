<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>Account</title></head>
<body>
<h1>Account</h1>
<p>Welcome, <?php echo account_escape($user['first_name'] . ' ' . $user['last_name']); ?>.</p>
<?php if ($user['role'] === 'admin') { ?><p><a href="admin_bidders.php">Manage bidders</a></p>
<?php } elseif ($user['role'] === 'bidder') { require dirname(__FILE__) . '/bidder_auctions.php'; } ?>
<form action="logout.php" method="post">
<input type="hidden" name="csrf" value="<?php echo account_escape($csrf); ?>">
<button type="submit">Sign out</button>
</form>
</body>
</html>
