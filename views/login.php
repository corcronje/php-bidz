<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>Sign in</title></head>
<body>
<h1>Sign in</h1>
<?php if (isset($_GET['registered']) && $_GET['registered'] === '1') { ?><p>Registration complete. Please sign in.</p><?php } ?>
<?php if ($error !== '') { ?><p><?php echo account_escape($error); ?></p><?php } ?>
<form action="login.php" method="post">
<input type="hidden" name="csrf" value="<?php echo account_escape($csrf); ?>">
<p><label>Email <input type="text" name="email" value="<?php echo account_escape($email); ?>"></label></p>
<p><label>Password <input type="password" name="password"></label></p>
<p><button type="submit">Sign in</button></p>
</form>
<p><a href="register.php">Register as a bidder</a></p>
</body>
</html>
