<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>Change password</title></head>
<body>
<h1>Change password</h1>
<?php if ($success) { ?>
<p role="status">Your password has been changed.</p>
<?php } ?>
<?php if (count($errors)) { ?>
<ul role="alert">
<?php foreach ($errors as $error) { ?>
<li><?php echo account_escape($error); ?></li>
<?php } ?>
</ul>
<?php } ?>
<p>Your new password must be 8 to 72 bytes and contain no NUL characters.</p>
<form action="change_password.php" method="post">
<input type="hidden" name="csrf" value="<?php echo account_escape($csrf); ?>">
<p><label for="current_password">Current password</label>
<input type="password" id="current_password" name="current_password" autocomplete="current-password"></p>
<p><label for="new_password">New password</label>
<input type="password" id="new_password" name="new_password" autocomplete="new-password"></p>
<p><label for="password_confirm">Confirm new password</label>
<input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password"></p>
<button type="submit">Change password</button>
</form>
<p><a href="account.php">Back to account</a></p>
</body>
</html>
